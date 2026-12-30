<?php

namespace App\Http\Controllers\ClientSpace;

use App\Enums\TicketStatus;
use App\Http\Middleware\ClientSpace\AuthenticateTicketClient;
use App\Mail\Tickets\ClientAccessLinkMail;
use App\Models\Company;
use App\Models\TicketFile;
use App\Models\User;
use App\Scopes\CompanyScope;
use App\Services\Tickets\ClientAccessLinks;
use App\Services\Tickets\ClientSpaceQuery;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Espace de suivi du client (paragraphe 8 du cahier des charges).
 *
 * Interface externe en lecture : le client consulte ses demandes, les reponses
 * qui lui sont destinees et les documents mis a sa disposition. Il n'a aucun
 * acces a l'administration (RG14) ; voir AuthenticateTicketClient.
 */
class TicketClientSpaceController extends Controller
{

    /** Echecs d'ouverture de lien toleres par IP, sur ACCESS_DECAY secondes. */
    const MAX_ACCESS_FAILURES = 10;

    const ACCESS_DECAY = 900;

    public function __construct(
        private readonly ClientAccessLinks $links,
        private readonly ClientSpaceQuery $query,
    ) {
    }

    /** Ouverture du lien personnel : pose la session puis retire le jeton de l'URL. */
    public function access(Request $request, string $token)
    {
        $limiterKey = 'ticket-client-access:' . $request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ACCESS_FAILURES)) {
            return $this->page('ticket-client.link-invalid', ['reason' => 'throttled'], 429);
        }

        $access = $this->links->resolve($token);
        $client = $access ? User::withoutGlobalScope(CompanyScope::class)->find($access->user_id) : null;

        if (!$client) {
            RateLimiter::hit($limiterKey, self::ACCESS_DECAY);

            return $this->page('ticket-client.link-invalid', ['reason' => 'invalid'], 404);
        }

        $request->session()->regenerate();
        $request->session()->put(AuthenticateTicketClient::SESSION_KEY, ['user_id' => $client->id, 'token_id' => $access->id]);

        $access->forceFill(['last_used_at' => now()])->save();

        return redirect()->route('ticket-client.dashboard');
    }

    public function dashboard(Request $request)
    {
        $client = $this->client($request);
        $tickets = $this->query->tickets($client)
            ->with(['service' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class)])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(15);
        $references = $this->query->tickets($client)->pluck('reference', 'id');

        return $this->page('ticket-client.dashboard', [
            'client' => $client,
            'counts' => $this->query->counts($client),
            'tickets' => $tickets,
            'activities' => $this->query->history($references->keys()->all(), 8),
            'references' => $references,
            'documents' => $this->query->documents($client, 10),
        ], 200, $client);
    }

    public function show(Request $request, string $reference)
    {
        $client = $this->client($request);
        $ticket = $this->query->find($client, $reference);

        abort_if(!$ticket, 404);

        $ticket->load(['service' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class)]);

        return $this->page('ticket-client.show', [
            'client' => $client,
            'ticket' => $ticket,
            'status' => TicketStatus::tryFrom((string) $ticket->status),
            'replies' => $this->query->replies($ticket),
            'activities' => $this->query->history([$ticket->id]),
        ], 200, $client);
    }

    public function download(Request $request, int $fileId)
    {
        $file = $this->query->file($this->client($request), $fileId);

        abort_if(!$file, 404);

        return download_local_s3($file, TicketFile::FILE_PATH . '/' . $file->ticket_reply_id . '/' . $file->hashname);
    }

    public function logout(Request $request)
    {
        $request->session()->forget(AuthenticateTicketClient::SESSION_KEY);
        $request->session()->regenerateToken();

        return redirect()->route('ticket-client.link.form')->with('ticket_client_notice', __('ticket-client.notices.logged_out'));
    }

    public function linkForm()
    {
        return $this->page('ticket-client.request-link');
    }

    /**
     * Demande d'un nouveau lien. La reponse est identique que l'adresse soit
     * connue ou non, et l'e-mail part apres la reponse : ni le message ni le
     * temps de reponse ne revelent qui est client.
     */
    public function requestLink(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:191']], [], ['email' => __('ticket-client.link.email')]);
        $email = Str::lower(trim($data['email']));

        $perIp = 'ticket-client-link-ip:' . $request->ip();
        $perEmail = 'ticket-client-link-mail:' . sha1($email);

        if (!RateLimiter::tooManyAttempts($perIp, 5) && !RateLimiter::tooManyAttempts($perEmail, 3)) {
            RateLimiter::hit($perIp, 900);
            RateLimiter::hit($perEmail, 3600);

            // Apres la reponse, une seule fois (le rappel reste enregistre
            // aupres de l'application, qui peut servir plusieurs requetes)
            $pending = true;
            app()->terminating(function () use (&$pending, $email) {
                if ($pending) {
                    $pending = false;
                    $this->sendLinkTo($email);
                }
            });
        }

        return redirect()->route('ticket-client.link.form')->with('ticket_client_notice', __('ticket-client.notices.link_requested'));
    }

    /** Envoie un lien au client de cette adresse, s'il a au moins une demande. */
    private function sendLinkTo(string $email): void
    {
        try {
            $client = User::withoutGlobalScope(CompanyScope::class)
                ->where('email', $email)
                ->whereHas('roles', fn ($q) => $q->where('name', 'client'))
                ->get()
                ->first(fn (User $user) => $this->query->tickets($user)->exists());

            if ($client) {
                self::mailLink($this->links, $client);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Cree un lien neuf et l'envoie au client (utilise aussi depuis la fiche ticket). */
    public static function mailLink(ClientAccessLinks $links, User $client): void
    {
        $company = $client->company_id ? Company::find($client->company_id) : null;

        Mail::to($client->email)->send(new ClientAccessLinkMail(
            $client,
            $links->issue($client),
            max(1, (int) config('tickets.client_link_days', 90)),
            $company?->company_name ?? global_setting()->global_app_name,
        ));
    }

    private function client(Request $request): User
    {
        return $request->attributes->get('ticket_client');
    }

    private function page(string $view, array $data = [], int $status = 200, ?User $client = null)
    {
        $company = $client?->company_id ? Company::find($client->company_id) : Company::query()->first();

        return response()->view($view, $data + [
            'brandName' => $company?->company_name ?? global_setting()->global_app_name,
            'brandLogo' => $company?->light_logo_url ?? global_setting()->light_logo_url,
            'tz' => $company?->timezone ?: config('app.timezone'),
        ], $status)->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

}

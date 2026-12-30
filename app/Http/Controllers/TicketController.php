<?php

namespace App\Http\Controllers;

use App\DataTables\TicketDataTable;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Helper\Reply;
use App\Http\Controllers\ClientSpace\TicketClientSpaceController;
use App\Http\Requests\Tickets\TicketMessageRequest;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Models\TicketReply;
use App\Models\TicketService;
use App\Models\User;
use App\Models\ClientAccessToken;
use App\Models\TicketNotification;
use App\Services\Tickets\TicketClientNotifier;
use App\Services\Tickets\ClientAccessLinks;
use App\Services\Tickets\TicketAccess;
use App\Services\Tickets\TicketActionException;
use App\Services\Tickets\TicketActivityPresenter;
use App\Services\Tickets\TicketListQuery;
use App\Services\Tickets\TicketRoutingService;
use App\Services\Tickets\TicketWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ecrans internes du module Tickets : liste, fiche et actions de traitement.
 *
 * Le controleur ne porte aucune regle metier : droits, transitions et
 * historique sont decides par TicketAccess et TicketWorkflowService. Il
 * valide les saisies, charge ce que les vues affichent et traduit un refus
 * metier (TicketActionException) en message pour l'utilisateur.
 *
 * Les actions repondent en JSON ($.easyAjax) ; la fiche se recharge ensuite.
 */
class TicketController extends AccountBaseController
{

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'tickets.menu';

        $this->middleware(function ($request, $next) {
            abort_403(!in_array('tickets', $this->user->modules) || in_array('client', user_roles()));

            return $next($request);
        });
    }

    public function index(TicketDataTable $dataTable, TicketListQuery $lists, TicketAccess $access)
    {
        abort_403(!$access->isAdmin(user()) && user()->permission('view_tickets') === 'none');

        if (!request()->ajax()) {
            $this->activeView = in_array(request('view'), TicketListQuery::VIEWS, true) ? request('view') : 'all';
            $this->counts = $lists->counts(user());
            $this->departments = Team::orderBy('team_name')->get(['id', 'team_name']);
            $this->services = TicketService::orderBy('position')->orderBy('label')->get(['id', 'label']);
            $this->applications = $lists->visible(user())->whereNotNull('tickets.application')
                ->distinct()->orderBy('tickets.application')->pluck('tickets.application');
            $this->statuses = TicketStatus::cases();
            $this->priorities = TicketPriority::cases();
            $this->clients = User::withoutGlobalScopes()
                ->whereIn('id', $lists->visible(user())->select('tickets.user_id')->distinct())
                ->orderBy('name')
                ->get(['id', 'name', 'email']);
            $this->canDelete = $this->canDelete($access);
        }

        return $dataTable->render('tickets.index', $this->data);
    }

    public function show($ticketNumber, TicketAccess $access, TicketRoutingService $routing, TicketActivityPresenter $presenter)
    {
        $ticket = Ticket::with([
            'requester.clientDetails',
            'agent',
            'department',
            'service',
            'requestType',
            'channel',
        ])->where('ticket_number', $ticketNumber)->firstOrFail();

        abort_403(!$access->canView(user(), $ticket));

        $this->ticket = $ticket;
        $this->pageTitle = $ticket->reference ?: ('#' . $ticket->ticket_number);

        $this->replies = TicketReply::with(['user', 'files'])
            ->where('ticket_id', $ticket->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $this->activities = $presenter->present($ticket->activities()->with('user')->reorder()->orderByDesc('id')->get());
        $this->documents = $this->replies->flatMap(fn ($reply) => $reply->files->map(function ($file) use ($reply) {
            $file->setRelation('reply', $reply);

            return $file;
        }));

        $this->canTreat = $access->canTreat(user(), $ticket);
        $this->canReply = $access->canReplyToClient(user(), $ticket);
        $this->canDelete = $this->canDelete($access) && $access->canView(user(), $ticket);
        $this->needsOrientation = $routing->needsOrientation($ticket);

        // Statuts proposes : transitions permises, rouverture selon les droits
        $courant = $ticket->statusEnum();
        $this->nextStatuses = array_values(array_filter(
            $courant->allowedTransitions(),
            fn (TicketStatus $s) => !$courant->isReopeningTo($s) || $access->canReopen(user(), $ticket)
        ));

        $this->departments = Team::orderBy('team_name')->get(['id', 'team_name']);
        $this->agents = $ticket->department_id
            ? User::withoutGlobalScopes()->whereIn('id', $access->activeMemberIds((int) $ticket->department_id))->orderBy('name')->get(['id', 'name', 'image', 'email'])
            : collect();
        $this->priorities = TicketPriority::cases();
        $this->possibleDuplicateOf = $ticket->requester?->clientDetails?->possible_duplicate_of;
        $this->clientEmails = TicketNotification::where('ticket_id', $ticket->id)->orderByDesc('id')->limit(30)->get();
        $this->clientLinks = $ticket->user_id ? [
            'active' => ClientAccessToken::valid()->where('user_id', $ticket->user_id)->count(),
            'lastOpened' => ClientAccessToken::where('user_id', $ticket->user_id)->max('last_used_at'),
        ] : null;

        return view('tickets.show', $this->data);
    }

    public function changeStatus(Request $request, $id, TicketWorkflowService $workflow)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(TicketStatus::values())],
            'message' => 'nullable|string|max:20000',
            'notify_client' => 'nullable|boolean',
        ]);

        return $this->act(fn () => $workflow->changeStatus(
            $this->ticket($id),
            $data['status'],
            user(),
            $this->html($data['message'] ?? null),
            (bool) ($data['notify_client'] ?? false)
        ), 'tickets.messages.statusChanged');
    }

    public function takeCharge($id, TicketWorkflowService $workflow)
    {
        return $this->act(fn () => $workflow->takeCharge($this->ticket($id), user()), 'tickets.messages.taken');
    }

    public function assign(Request $request, $id, TicketWorkflowService $workflow)
    {
        $data = $request->validate(['agent_id' => 'nullable|integer']);

        $agent = !empty($data['agent_id']) ? User::withoutGlobalScopes()->findOrFail($data['agent_id']) : null;

        return $this->act(fn () => $workflow->assignAgent($this->ticket($id), $agent, user()), 'tickets.messages.assigned');
    }

    public function transfer(Request $request, $id, TicketWorkflowService $workflow)
    {
        $data = $request->validate([
            'department_id' => 'nullable|integer',
            'reason' => 'nullable|string|max:1000',
        ]);

        return $this->act(fn () => $workflow->transferDepartment(
            $this->ticket($id),
            !empty($data['department_id']) ? (int) $data['department_id'] : null,
            user(),
            isset($data['reason']) ? trim($data['reason']) : null
        ), 'tickets.messages.transferred');
    }

    public function priority(Request $request, $id, TicketWorkflowService $workflow)
    {
        $data = $request->validate(['priority' => ['required', Rule::in(TicketPriority::values())]]);

        return $this->act(fn () => $workflow->changePriority($this->ticket($id), $data['priority'], user()), 'tickets.messages.priorityChanged');
    }

    public function dueDate(Request $request, $id, TicketWorkflowService $workflow)
    {
        $data = $request->validate(['due_date' => 'nullable|date_format:Y-m-d']);

        return $this->act(fn () => $workflow->setDueDate($this->ticket($id), $data['due_date'] ?? null, user()), 'tickets.messages.dueDateChanged');
    }

    public function storeMessage(TicketMessageRequest $request, $id, TicketWorkflowService $workflow)
    {
        $ticket = $this->ticket($id);
        $message = $this->html($request->input('message')) ?? '';
        $files = $request->file('files', []);

        if ($request->input('type') === 'reply') {
            return $this->act(fn () => $workflow->replyToClient($ticket, user(), $message, $files), 'tickets.messages.replySent');
        }

        return $this->act(fn () => $workflow->addNote($ticket, user(), $message, $files), 'tickets.messages.noteAdded');
    }

    public function fileVisibility(Request $request, $fileId, TicketWorkflowService $workflow)
    {
        $data = $request->validate(['visible' => 'required|boolean']);
        $file = $this->file($fileId);

        return $this->act(fn () => $workflow->setFileVisibility($file, (bool) $data['visible'], user()), 'tickets.messages.fileVisibility');
    }

    public function downloadFile($fileId, TicketAccess $access)
    {
        $file = $this->file($fileId);
        $reply = TicketReply::withTrashed()->findOrFail($file->ticket_reply_id);
        $ticket = Ticket::findOrFail($reply->ticket_id);

        abort_403(!$access->canView(user(), $ticket));

        return download_local_s3($file, TicketFile::FILE_PATH . '/' . $file->ticket_reply_id . '/' . $file->hashname);
    }

    public function destroy($id, TicketAccess $access)
    {
        $ticket = $this->ticket($id);

        abort_403(!$this->canDelete($access) || !$access->canView(user(), $ticket));

        $ticket->delete();

        return Reply::redirect(route('tickets.index'), __('tickets.messages.deleted'));
    }

    /**
     * Supprimer un ticket est reserve aux droits complets : un ticket est la
     * trace d'une demande client, il se ferme plutot qu'il ne s'efface.
     */
    private function canDelete(TicketAccess $access): bool
    {
        return $access->isAdmin(user()) || user()->permission('delete_tickets') === 'all';
    }

    /** Envoie au client un lien neuf vers son espace de suivi (paragraphe 8.4). */
    public function sendClientLink($id, TicketAccess $access, ClientAccessLinks $links)
    {
        $ticket = $this->ticket($id);

        abort_403(!$access->canReplyToClient(user(), $ticket));

        $client = $ticket->requester;

        if (!$client?->email) {
            return Reply::error(__('tickets.messages.clientLinkNoEmail'));
        }

        try {
            TicketClientSpaceController::mailLink($links, $client);
        } catch (\Throwable $e) {
            report($e);

            return Reply::error(__('tickets.messages.clientLinkFailed'));
        }

        return Reply::success(__('tickets.messages.clientLinkSent'));
    }

    /** Renvoie un e-mail au client (nouvelle serie de tentatives, envoi immediat). */
    public function resendNotification($notificationId, TicketAccess $access, TicketClientNotifier $notifier)
    {
        $notification = TicketNotification::findOrFail((int) $notificationId);
        $ticket = $this->ticket($notification->ticket_id);

        abort_403(!$access->canReplyToClient(user(), $ticket));

        if (!$notifier->resend($notification)) {
            return Reply::error(__('tickets.messages.emailResendFailed', ['error' => (string) $notification->fresh()->last_error]));
        }

        return Reply::success(__('tickets.messages.emailResent'));
    }

    /** Revoque tous les liens de suivi du client : l'acces a son espace est coupe aussitot. */
    public function revokeClientLinks($id, TicketAccess $access, ClientAccessLinks $links)
    {
        $ticket = $this->ticket($id);

        abort_403(!$access->canReplyToClient(user(), $ticket) || !$ticket->requester);

        return Reply::success(__('tickets.messages.clientLinksRevoked', ['count' => $links->revokeAll($ticket->requester)]));
    }

    private function ticket($id): Ticket
    {
        return Ticket::findOrFail((int) $id);
    }

    private function file($id): TicketFile
    {
        return TicketFile::findOrFail((int) $id);
    }

    /** Texte saisi -> HTML sur : echappe, retours a la ligne conserves. */
    private function html(?string $text): ?string
    {
        $text = $text === null ? null : trim($text);

        return $text === null || $text === '' ? null : nl2br(e($text), false);
    }

    /** Execute une action metier ; un refus devient un message d'erreur. */
    private function act(callable $action, string $successKey): array
    {
        try {
            $action();
        } catch (TicketActionException $e) {
            return Reply::error($e->getMessage(), $e->reason);
        }

        return Reply::success(__($successKey));
    }

}

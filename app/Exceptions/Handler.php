<?php

namespace App\Exceptions;

use App\Http\Portal\PortalException;
use App\Http\Portal\PortalResponse;
use Froiden\RestAPI\Exceptions\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Throwable;

class Handler extends ExceptionHandler
{

    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        ApiException::class,
        PortalException::class,
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {

        $this->renderable(function (ApiException $e, $request) {
            return response()->json($e, 403);
        });

        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (\Exception $e) {
            if ($e->getPrevious() instanceof \Illuminate\Session\TokenMismatchException) {
                return redirect()->route('login');
            }
        });

        $this->renderable(function (InvalidSignatureException $e) {
            return response()->view('errors.link-expired', [], 403);
        });
    }

    public function report(Throwable $exception)
    {
        if (app()->bound('sentry') && $this->shouldReport($exception) && config('services.sentry.enabled')) {
            app('sentry')->captureException($exception);
        }

        parent::report($exception);
    }

    /**
     * Convert a validation exception into a JSON response.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Illuminate\Validation\ValidationException $exception
     * @return \Illuminate\Http\JsonResponse
     */
    protected function invalidJson($request, ValidationException $exception)
    {
        return response()->json([
            'message' => __('validation.givenDataInvalid'),
            'errors' => $exception->errors(),
        ], $exception->status);
    }

    public function render($request, Throwable $exception)
    {
        if (PortalResponse::isPortalRequest($request)) {
            return $this->renderPortal($request, $exception);
        }

        if ($exception instanceof TokenMismatchException) {

            return redirect(route('login'))->with('message', 'You page session expired. Please try again');
        }

        return parent::render($request, $exception);
    }

    /**
     * L'API du Portail Clients repond toujours avec son enveloppe d'erreur JSON.
     * Voir aussi PortalAwareExceptionHandler, le gestionnaire effectivement enregistre.
     */
    protected function renderPortal($request, Throwable $exception)
    {
        return PortalResponse::error($request, $this->toPortalException($exception));
    }

    /**
     * Traduit toute exception levee sur l'API du portail en code d'erreur du contrat.
     * Les details internes (message, trace) ne sont jamais exposes au portail.
     */
    private function toPortalException(Throwable $e): PortalException
    {
        if ($e instanceof PortalException) {
            return $e;
        }

        if ($e instanceof ValidationException) {
            return PortalException::validation($e->errors());
        }

        if ($e instanceof ModelNotFoundException) {
            return PortalException::notFound('Ressource introuvable.');
        }

        if ($e instanceof PostTooLargeException) {
            return PortalException::payloadTooLarge('Le corps de la requête dépasse la taille autorisée.');
        }

        if ($e instanceof ThrottleRequestsException) {
            return PortalException::rateLimited((int) ($e->getHeaders()['Retry-After'] ?? 60));
        }

        if ($e instanceof HttpExceptionInterface) {
            return match (true) {
                $e->getStatusCode() === 503 => new PortalException(
                    PortalException::SERVICE_UNAVAILABLE,
                    'Service temporairement indisponible, réessayez plus tard.',
                    503,
                    null,
                    ['Retry-After' => (int) ($e->getHeaders()['Retry-After'] ?? 60)]
                ),
                in_array($e->getStatusCode(), [404, 405]) => PortalException::notFound('Ressource introuvable.'),
                $e->getStatusCode() === 403 => PortalException::forbidden(),
                $e->getStatusCode() === 401 => PortalException::unauthenticated(),
                default => new PortalException(PortalException::INTERNAL_ERROR, 'Erreur interne, réessayez plus tard.', 500),
            };
        }

        return new PortalException(PortalException::INTERNAL_ERROR, 'Erreur interne, réessayez plus tard.', 500);
    }

}

@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/tickets.css') }}?v={{ @filemtime(public_path('css/tickets.css')) }}">
@endpush

@section('filter-section')
    <x-dck.back :href="route('tickets.index')" :libelle="__('tickets.back')" />
@endsection

@php
    $status = $ticket->statusEnum();
    $timezone = company()->timezone;
    $dateFormat = company()->date_format;
    $fmt = fn ($date) => $date ? $date->copy()->timezone($timezone)->translatedFormat($dateFormat . ' H:i') : '--';
    $isLate = $ticket->due_date && $ticket->due_date->lt(now()->startOfDay()) && $status->isActive();
@endphp

@section('content')
    <div class="content-wrapper dck-front" id="ticket-page" data-ticket="{{ $ticket->id }}">

        {{-- ═══ EN-TETE ═══ --}}
        <div class="tk-head">
            <div>
                <span class="dck-ref">{{ $ticket->reference ?: '#' . $ticket->ticket_number }}</span>
                <h1>{{ $ticket->subject }}</h1>
                <div class="tk-head__meta">
                    <x-tickets.status :status="$status" />
                    <x-tickets.priority :priority="$ticket->priority" />
                    @if ($isLate)
                        <span class="dck-badge is-err">@lang('tickets.late')</span>
                    @endif
                    <span>@lang('tickets.receivedAt') {{ $fmt($ticket->created_at) }}</span>
                </div>
            </div>

            <div class="tk-head__acts">
                @if ($canTreat && $status->isActive() && (int) $ticket->agent_id !== (int) user()->id)
                    <x-forms.button-primary icon="hand-paper" class="tk-action" data-url="{{ route('tickets.take', $ticket->id) }}">
                        @lang('tickets.takeCharge')
                    </x-forms.button-primary>
                @endif

                @if ($canDelete)
                    <x-forms.button-secondary icon="trash" id="delete-ticket">
                        @lang('tickets.delete')
                    </x-forms.button-secondary>
                @endif
            </div>
        </div>

        @if ($needsOrientation && $status->isActive())
            <div class="tk-alert"><i class="fa fa-exclamation-triangle mr-1"></i> @lang('tickets.toOrientHint')</div>
        @endif

        @if ($possibleDuplicateOf)
            <div class="tk-alert">
                <i class="fa fa-user-friends mr-1"></i> @lang('tickets.possibleDuplicate')
                <a href="{{ route('clients.show', $possibleDuplicateOf) }}" class="ml-1">@lang('tickets.clientProfile')</a>
            </div>
        @endif

        <div class="tk-layout">

            {{-- ═══ COLONNE PRINCIPALE ═══ --}}
            <div>

                {{-- Echanges : demande initiale, reponses, notes internes --}}
                <div class="dck-card mb-3">
                    <div class="tk-section">
                        <h3>@lang('tickets.conversation')</h3>

                        @forelse ($replies as $reply)
                            @php
                                $fromClient = (int) $reply->user_id === (int) $ticket->user_id;
                                $isNote = $reply->type === 'note';
                            @endphp
                            <article @class(['tk-msg', 'is-client' => $fromClient, 'is-note' => $isNote]) id="reply-{{ $reply->id }}">
                                <div class="tk-msg__head">
                                    <strong>{{ $reply->user?->name ?? $ticket->requester_name }}</strong>
                                    @if ($fromClient)
                                        <span class="dck-badge is-wait">@lang('tickets.clientMessage')</span>
                                    @elseif ($isNote)
                                        <span class="dck-badge is-warn">@lang('tickets.teamNote')</span>
                                    @else
                                        <span class="dck-badge is-info">@lang('tickets.teamReply')</span>
                                    @endif
                                    <span class="ml-auto">{{ $fmt($reply->created_at) }}</span>
                                </div>

                                <div class="tk-msg__body">{!! $reply->safeMessage() !!}</div>

                                @if ($reply->files->isNotEmpty())
                                    <div class="tk-files">
                                        @foreach ($reply->files as $file)
                                            <span class="tk-file">
                                                <i class="fa fa-paperclip text-dark-grey"></i>
                                                <a href="{{ route('tickets.files.download', $file->id) }}">{{ $file->filename }}</a>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </article>
                        @empty
                            <p class="text-dark-grey f-13 mb-0">@lang('tickets.noMessage')</p>
                        @endforelse
                    </div>
                </div>

                {{-- Redaction : reponse au client ou note interne --}}
                @if ($canTreat)
                    <div class="dck-card mb-3 tk-composer">
                        <div class="tk-section">
                            <form id="message-form" method="POST" action="{{ route('tickets.messages.store', $ticket->id) }}" enctype="multipart/form-data">
                                @csrf
                                <input type="hidden" name="type" id="message-type" value="{{ $canReply ? 'reply' : 'note' }}">

                                <ul class="nav nav-tabs mb-3" role="tablist">
                                    @if ($canReply)
                                        <li class="nav-item">
                                            <a class="nav-link active tk-type" href="javascript:;" data-type="reply">@lang('tickets.replyToClient')</a>
                                        </li>
                                    @endif
                                    <li class="nav-item">
                                        <a @class(['nav-link tk-type', 'active' => !$canReply]) href="javascript:;" data-type="note">@lang('tickets.internalNote')</a>
                                    </li>
                                </ul>

                                <textarea class="form-control f-14" name="message" id="message" rows="5"
                                          aria-label="@lang('tickets.message')"></textarea>
                                <p class="tk-hint" id="message-hint"
                                   data-reply="@lang('tickets.replyHint')" data-note="@lang('tickets.internalNoteHint')">
                                    {{ $canReply ? __('tickets.replyHint') : __('tickets.internalNoteHint') }}
                                </p>

                                <div class="d-flex flex-wrap align-items-center justify-content-between mt-3">
                                    <div>
                                        <label class="f-13 text-dark-grey mb-1" for="message-files">@lang('tickets.attachments')</label>
                                        <input type="file" name="files[]" id="message-files" multiple class="d-block f-13"
                                               accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx">
                                        <p class="tk-hint">@lang('tickets.attachmentsHint')</p>
                                    </div>
                                    <x-forms.button-primary id="send-message" icon="paper-plane">@lang('tickets.send')</x-forms.button-primary>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif

                {{-- Documents du ticket --}}
                <div class="dck-card mb-3">
                    <div class="tk-section">
                        <h3>@lang('tickets.documents')</h3>

                        @forelse ($documents as $file)
                            <div class="tk-file mb-2">
                                <i class="fa fa-file-alt text-dark-grey"></i>
                                <a href="{{ route('tickets.files.download', $file->id) }}" class="text-truncate">{{ $file->filename }}</a>
                                <span class="tk-file__vis ml-auto">
                                    {{ $file->visible_to_client ? __('tickets.visibleToClient') : __('tickets.hiddenFromClient') }}
                                </span>
                                @if ($canTreat && $file->reply?->type !== 'note')
                                    <a href="javascript:;" class="f-12 tk-file-visibility"
                                       data-url="{{ route('tickets.files.visibility', $file->id) }}"
                                       data-visible="{{ $file->visible_to_client ? 0 : 1 }}">
                                        {{ $file->visible_to_client ? __('tickets.hideFromClient') : __('tickets.showToClient') }}
                                    </a>
                                @endif
                            </div>
                        @empty
                            <p class="text-dark-grey f-13 mb-0">@lang('tickets.noDocument')</p>
                        @endforelse
                    </div>
                </div>

            </div>

            {{-- ═══ COLONNE LATERALE ═══ --}}
            <aside>

                {{-- Traitement --}}
                <div class="dck-card mb-3">
                    <div class="tk-section">
                        <h3>@lang('tickets.treatment')</h3>

                        @if ($canTreat)
                            {{-- Statut --}}
                            @if (count($nextStatuses))
                                <form class="tk-form mb-3" data-url="{{ route('tickets.status', $ticket->id) }}">
                                    <label class="f-13 text-dark-grey mb-1" for="ticket-status">@lang('tickets.changeStatus')</label>
                                    <select name="status" id="ticket-status" class="form-control select-picker">
                                        @foreach ($nextStatuses as $next)
                                            <option value="{{ $next->value }}">{{ $next->label() }}</option>
                                        @endforeach
                                    </select>
                                    @if ($canReply)
                                        <textarea name="message" class="form-control f-13 mt-2" rows="2"
                                                  placeholder="@lang('tickets.statusMessage')"></textarea>
                                        <p class="tk-hint">@lang('tickets.statusMessageHint')</p>
                                        <div class="form-check mt-1">
                                            <input type="checkbox" class="form-check-input" name="notify_client" value="1" id="notify-client" checked>
                                            <label class="form-check-label f-13" for="notify-client">@lang('tickets.notifyClient')</label>
                                        </div>
                                    @endif
                                    <button type="submit" class="btn btn-sm btn-primary mt-2">@lang('tickets.save')</button>
                                </form>
                            @endif

                            {{-- Departement --}}
                            <form class="tk-form mb-3" data-url="{{ route('tickets.transfer', $ticket->id) }}">
                                <label class="f-13 text-dark-grey mb-1" for="ticket-department">@lang('tickets.department')</label>
                                <select name="department_id" id="ticket-department" class="form-control select-picker" data-live-search="true" data-size="8">
                                    <option value="">@lang('tickets.noDepartment')</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}" @selected((int) $ticket->department_id === (int) $department->id)>
                                            {{ $department->team_name }}
                                        </option>
                                    @endforeach
                                </select>
                                <input type="text" name="reason" class="form-control f-13 mt-2" maxlength="1000"
                                       placeholder="@lang('tickets.transferReason')">
                                <button type="submit" class="btn btn-sm btn-secondary mt-2">@lang('tickets.transfer')</button>
                            </form>

                            {{-- Collaborateur (membres actifs du departement) --}}
                            <form class="tk-form mb-3" data-url="{{ route('tickets.assign', $ticket->id) }}">
                                <label class="f-13 text-dark-grey mb-1" for="ticket-agent">@lang('tickets.agent')</label>
                                <select name="agent_id" id="ticket-agent" class="form-control select-picker" data-live-search="true" data-size="8">
                                    <option value="">@lang('tickets.notAssigned')</option>
                                    @foreach ($agents as $agent)
                                        <option value="{{ $agent->id }}" @selected((int) $ticket->agent_id === (int) $agent->id)>{{ $agent->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm btn-secondary mt-2">@lang('tickets.assign')</button>
                            </form>

                            {{-- Priorite --}}
                            <form class="tk-form mb-3" data-url="{{ route('tickets.priority', $ticket->id) }}">
                                <label class="f-13 text-dark-grey mb-1" for="ticket-priority">@lang('tickets.priority')</label>
                                <select name="priority" id="ticket-priority" class="form-control select-picker">
                                    @foreach ($priorities as $priority)
                                        <option value="{{ $priority->value }}" @selected($ticket->priority === $priority->value)>{{ $priority->label() }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm btn-secondary mt-2">@lang('tickets.save')</button>
                            </form>

                            {{-- Echeance --}}
                            <form class="tk-form" data-url="{{ route('tickets.due_date', $ticket->id) }}">
                                <label class="f-13 text-dark-grey mb-1" for="ticket-due-date">@lang('tickets.dueDate')</label>
                                <input type="date" name="due_date" id="ticket-due-date" class="form-control f-13"
                                       value="{{ $ticket->due_date?->format('Y-m-d') }}">
                                <button type="submit" class="btn btn-sm btn-secondary mt-2">@lang('tickets.save')</button>
                            </form>
                        @else
                            <dl class="tk-props">
                                <div><dt>@lang('tickets.department')</dt><dd>{{ $ticket->department?->team_name ?? __('tickets.noDepartment') }}</dd></div>
                                <div><dt>@lang('tickets.agent')</dt><dd>{{ $ticket->agent?->name ?? __('tickets.notAssigned') }}</dd></div>
                                <div><dt>@lang('tickets.dueDate')</dt><dd>{{ $ticket->due_date?->translatedFormat($dateFormat) ?? '--' }}</dd></div>
                            </dl>
                        @endif
                    </div>
                </div>

                {{-- Informations --}}
                <div class="dck-card mb-3">
                    <div class="tk-section">
                        <h3>@lang('tickets.information')</h3>
                        <dl class="tk-props">
                            <div>
                                <dt>@lang('tickets.requester')</dt>
                                <dd>
                                    @if ($ticket->requester)
                                        <a href="{{ route('clients.show', $ticket->user_id) }}">{{ $ticket->requester->name }}</a>
                                    @else
                                        {{ $ticket->requester_name ?: '--' }}
                                    @endif
                                </dd>
                            </div>
                            <div><dt>@lang('tickets.company')</dt><dd>{{ $ticket->requester_company ?: ($ticket->requester?->clientDetails?->company_name ?: '--') }}</dd></div>
                            <div><dt>@lang('tickets.email')</dt><dd>{{ $ticket->requester_email ?: ($ticket->requester?->email ?: '--') }}</dd></div>
                            <div><dt>@lang('tickets.phone')</dt><dd>{{ $ticket->requester_phone ?: ($ticket->requester?->mobile ?: '--') }}</dd></div>
                            <div><dt>@lang('tickets.application')</dt><dd>{{ $ticket->application ?: '--' }}</dd></div>
                            <div><dt>@lang('tickets.service')</dt><dd>{{ $ticket->service?->label ?? '--' }}</dd></div>
                            <div><dt>@lang('tickets.requestType')</dt><dd>{{ $ticket->requestType?->type ?? '--' }}</dd></div>
                            <div>
                                <dt>@lang('tickets.source')</dt>
                                <dd>{{ $ticket->source === \App\Models\Ticket::SOURCE_PORTAL ? __('tickets.sourcePortal') : __('tickets.sourceInternal') }}</dd>
                            </div>
                            @if ($ticket->external_reference)
                                <div><dt>@lang('tickets.reference') portail</dt><dd><span class="dck-ref">{{ $ticket->external_reference }}</span></dd></div>
                            @endif
                            <div><dt>@lang('tickets.receivedAt')</dt><dd>{{ $fmt($ticket->created_at) }}</dd></div>
                            @if ($ticket->taken_at)
                                <div><dt>@lang('tickets.takenAt')</dt><dd>{{ $fmt($ticket->taken_at) }}</dd></div>
                            @endif
                            @if ($ticket->resolved_at)
                                <div><dt>@lang('tickets.resolvedAt')</dt><dd>{{ $fmt($ticket->resolved_at) }}</dd></div>
                            @endif
                            @if ($ticket->close_date && $status === \App\Enums\TicketStatus::Closed)
                                <div><dt>@lang('tickets.closedAt')</dt><dd>{{ \Carbon\Carbon::parse($ticket->close_date)->translatedFormat($dateFormat) }}</dd></div>
                            @endif
                        </dl>
                    </div>
                </div>

                {{-- Espace de suivi du client --}}
                @if ($canReply && $clientLinks && $ticket->requester)
                    <div class="dck-card mb-3">
                        <div class="tk-section">
                            <h3>@lang('tickets.clientSpace.title')</h3>
                            <dl class="tk-props">
                                <div><dt>@lang('tickets.clientSpace.activeLinks')</dt><dd>{{ $clientLinks['active'] }}</dd></div>
                                <div>
                                    <dt>@lang('tickets.clientSpace.lastOpened')</dt>
                                    <dd>{{ $clientLinks['lastOpened'] ? $fmt(\Carbon\Carbon::parse($clientLinks['lastOpened'])) : __('tickets.clientSpace.never') }}</dd>
                                </div>
                            </dl>
                            <p class="f-12 text-dark-grey mt-2 mb-3">@lang('tickets.clientSpace.hint', ['days' => (int) config('tickets.client_link_days', 90)])</p>
                            <div class="d-flex flex-wrap" style="gap:8px">
                                <button type="button" class="btn btn-sm btn-primary tk-action" data-url="{{ route('tickets.client_link.send', $ticket->id) }}">
                                    <i class="bi bi-envelope"></i> @lang('tickets.clientSpace.send')
                                </button>
                                @if ($clientLinks['active'] > 0)
                                    <button type="button" class="btn btn-sm btn-secondary tk-action" data-url="{{ route('tickets.client_link.revoke', $ticket->id) }}">
                                        <i class="bi bi-slash-circle"></i> @lang('tickets.clientSpace.revoke')
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                {{-- E-mails au client --}}
                @if ($canTreat)
                    <div class="dck-card mb-3">
                        <div class="tk-section">
                            <h3>@lang('tickets.clientEmails.title')</h3>
                            @if ($clientEmails->isEmpty())
                                <p class="f-13 text-dark-grey mb-0">@lang('tickets.clientEmails.none')</p>
                            @else
                                <ul class="tk-timeline">
                                    @foreach ($clientEmails as $email)
                                        @php($tone = ['sent' => 'ok', 'failed' => 'err', 'retrying' => 'warn'][$email->status] ?? 'wait')
                                        <li>
                                            <div class="d-flex justify-content-between align-items-start" style="gap:8px">
                                                <span>{{ __('tickets.clientEmails.events.' . $email->event) }}</span>
                                                <span class="dck-badge is-{{ $tone }}">{{ __('tickets.clientEmails.statuses.' . $email->status) }}</span>
                                            </div>
                                            <small class="text-dark-grey d-block">
                                                {{ $fmt($email->sent_at ?? $email->created_at) }} · {{ $email->recipient_email }}
                                                @if ($email->status !== 'sent' && $email->attempts)
                                                    · @lang('tickets.clientEmails.attempts', ['count' => $email->attempts])
                                                @endif
                                                @if ($email->status === 'retrying' && $email->next_attempt_at)
                                                    · @lang('tickets.clientEmails.nextAttempt', ['date' => $fmt($email->next_attempt_at)])
                                                @endif
                                            </small>
                                            @if ($email->last_error && $email->status !== 'sent')
                                                <small class="text-red d-block">{{ \Illuminate\Support\Str::limit($email->last_error, 160) }}</small>
                                            @endif
                                            @if ($canReply && in_array($email->status, ['failed', 'retrying']))
                                                <button type="button" class="btn btn-sm btn-secondary mt-1 tk-action" data-url="{{ route('tickets.notifications.resend', $email->id) }}">
                                                    <i class="bi bi-arrow-repeat"></i> @lang('tickets.clientEmails.resend')
                                                </button>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Historique --}}
                <div class="dck-card mb-3">
                    <div class="tk-section">
                        <h3>@lang('tickets.history')</h3>
                        @if ($activities->isEmpty())
                            <p class="text-dark-grey f-13 mb-0">@lang('tickets.noActivity')</p>
                        @else
                            <ul class="tk-timeline">
                                @foreach ($activities as $activity)
                                    <li>
                                        {{ $activity['text'] }}
                                        @if ($activity['reason'])
                                            <em class="d-block f-12">« {{ $activity['reason'] }} »</em>
                                        @endif
                                        <small>{{ $activity['by'] }} · {{ $fmt($activity['at']) }}</small>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function () {
            const token = '{{ csrf_token() }}';
            const reload = (response) => {
                if (response.status === 'success') {
                    window.location.reload();
                }
            };

            // Formulaires de traitement (statut, departement, collaborateur, priorite, echeance)
            $('body').on('submit', '.tk-form', function (e) {
                e.preventDefault();
                const form = $(this);

                $.easyAjax({
                    url: form.data('url'),
                    type: 'POST',
                    container: form,
                    blockUI: true,
                    disableButton: true,
                    buttonSelector: form.find('button[type=submit]'),
                    data: form.serialize() + '&_token=' + token,
                    success: reload
                });
            });

            // Prise en charge
            $('body').on('click', '.tk-action', function () {
                $.easyAjax({
                    url: $(this).data('url'),
                    type: 'POST',
                    blockUI: true,
                    data: {_token: token},
                    success: reload
                });
            });

            // Visibilite d'un document pour le client
            $('body').on('click', '.tk-file-visibility', function () {
                $.easyAjax({
                    url: $(this).data('url'),
                    type: 'POST',
                    blockUI: true,
                    data: {_token: token, visible: $(this).data('visible')},
                    success: reload
                });
            });

            // Choix entre reponse au client et note interne
            $('.tk-type').on('click', function () {
                const type = $(this).data('type');
                $('.tk-type').removeClass('active');
                $(this).addClass('active');
                $('#message-type').val(type);
                $('#message-hint').text($('#message-hint').data(type));
            });

            // Envoi d'un message avec pieces jointes
            $('#send-message').on('click', function (e) {
                e.preventDefault();

                $.easyAjax({
                    url: $('#message-form').attr('action'),
                    container: '#message-form',
                    type: 'POST',
                    file: true,
                    blockUI: true,
                    disableButton: true,
                    buttonSelector: '#send-message',
                    success: reload
                });
            });

            // Suppression du ticket
            $('#delete-ticket').on('click', function () {
                Swal.fire({
                    title: "@lang('messages.sweetAlertTitle')",
                    text: "@lang('tickets.deleteConfirm')",
                    icon: 'warning',
                    showCancelButton: true,
                    focusConfirm: false,
                    confirmButtonText: "@lang('messages.confirmDelete')",
                    cancelButtonText: "@lang('app.cancel')",
                    customClass: {
                        confirmButton: 'btn btn-primary mr-3',
                        cancelButton: 'btn btn-secondary'
                    },
                    showClass: {popup: 'swal2-noanimation', backdrop: 'swal2-noanimation'},
                    buttonsStyling: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.easyAjax({
                            url: "{{ route('tickets.destroy', $ticket->id) }}",
                            type: 'POST',
                            blockUI: true,
                            data: {_token: token, _method: 'DELETE'}
                        });
                    }
                });
            });
        });
    </script>
@endpush

@extends('layouts.app')

@section('content')

    <!-- SETTINGS START -->
    <div class="w-100 d-flex">

        <x-setting-sidebar :activeMenu="$activeSettingMenu" />

        <x-setting-card>
            <x-slot name="header">
                <div class="s-b-n-header" id="tabs">
                    <h2 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">@lang($pageTitle)</h2>
                </div>
            </x-slot>

            <div class="col-lg-12 col-md-12 w-100 p-4">

                {{-- Orientation automatique des services vers les departements --}}
                <h4 class="f-16 font-weight-semibold mb-1">@lang('tickets.settingsPage.routingTitle')</h4>
                <p class="f-13 text-dark-grey mb-3">@lang('tickets.settingsPage.routingHelp')</p>

                <div class="table-responsive mb-4">
                    <table class="table table-bordered f-13 mb-0" id="ticket-services">
                        <thead class="bg-additional-grey">
                            <tr>
                                <th>@lang('tickets.settingsPage.code')</th>
                                <th>@lang('tickets.settingsPage.label')</th>
                                <th>@lang('tickets.department')</th>
                                <th class="text-center" style="width:90px">@lang('tickets.settingsPage.position')</th>
                                <th class="text-center" style="width:70px">@lang('tickets.settingsPage.active')</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($services as $service)
                                <tr>
                                    <td><code>{{ $service->code }}</code></td>
                                    <td>
                                        <input type="text" class="form-control f-13" maxlength="150"
                                               name="services[{{ $service->id }}][label]" value="{{ $service->label }}"
                                               aria-label="@lang('tickets.settingsPage.label') {{ $service->code }}">
                                    </td>
                                    <td>
                                        <select class="form-control select-picker" data-live-search="true" data-size="8" data-container="body"
                                                name="services[{{ $service->id }}][department_id]"
                                                aria-label="@lang('tickets.department') {{ $service->code }}">
                                            <option value="">@lang('tickets.settingsPage.noRouting')</option>
                                            @foreach ($departments as $department)
                                                <option value="{{ $department->id }}" @selected((int) $service->department_id === (int) $department->id)>
                                                    {{ $department->team_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" class="form-control f-13 text-center" min="0" max="1000"
                                               name="services[{{ $service->id }}][position]" value="{{ $service->position }}"
                                               aria-label="@lang('tickets.settingsPage.position') {{ $service->code }}">
                                    </td>
                                    <td class="text-center align-middle">
                                        <input type="hidden" name="services[{{ $service->id }}][is_active]" value="0">
                                        <input type="checkbox" name="services[{{ $service->id }}][is_active]" value="1"
                                               @checked($service->is_active)
                                               aria-label="@lang('tickets.settingsPage.active') {{ $service->code }}">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Acces API du Portail Clients (lecture seule) --}}
                <h4 class="f-16 font-weight-semibold mb-1">@lang('tickets.settingsPage.apiTitle')</h4>
                <p class="f-13 text-dark-grey mb-3">@lang('tickets.settingsPage.apiHelp')</p>

                <div class="table-responsive">
                    <table class="table table-bordered f-13 mb-0">
                        <thead class="bg-additional-grey">
                            <tr>
                                <th>@lang('tickets.settingsPage.apiName')</th>
                                <th>@lang('tickets.settingsPage.apiPrefix')</th>
                                <th>@lang('tickets.settingsPage.apiLastUsed')</th>
                                <th>@lang('tickets.settingsPage.apiState')</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($apiClients as $apiClient)
                                <tr>
                                    <td>{{ $apiClient->name }}</td>
                                    <td><code>{{ $apiClient->key_prefix }}…</code></td>
                                    <td>{{ $apiClient->last_used_at?->timezone(company()->timezone)->translatedFormat(company()->date_format . ' H:i') ?? '--' }}</td>
                                    <td>
                                        @if ($apiClient->isRevoked())
                                            <span class="badge badge-secondary">@lang('tickets.settingsPage.apiRevoked')</span>
                                        @else
                                            <span class="badge badge-success">@lang('tickets.settingsPage.apiActive')</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-dark-grey">@lang('tickets.settingsPage.apiNone')</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <x-slot name="action">
                <div class="w-100 border-top-grey">
                    <x-setting-form-actions>
                        <x-forms.button-primary id="save-form" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    </x-setting-form-actions>
                </div>
            </x-slot>

        </x-setting-card>

    </div>
    <!-- SETTINGS END -->
@endsection

@push('scripts')
    <script>
        $('#save-form').click(function () {
            $.easyAjax({
                url: "{{ route('ticket-settings.services') }}",
                container: '#editSettings',
                type: 'POST',
                data: $('#editSettings').serialize(),
                disableButton: true,
                blockUI: true,
                buttonSelector: '#save-form'
            });
        });
    </script>
@endpush

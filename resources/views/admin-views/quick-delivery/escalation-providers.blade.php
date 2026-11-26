@extends('layouts.admin.app')

@section('title', translate('Escalation Providers'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Quick Delivery') }}</h2>
        </div>
        @include('admin-views.quick-delivery._menu')

        <div class="bg-info bg-opacity-10 fs-12 px-12 py-10 text-dark rounded-8 mb-3">
            {{ translate('Credentials are encrypted and never shown again once saved. Leave a secret blank to keep the stored one. Email uses the mail configuration under third party setup.') }}
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ translate('WhatsApp (Meta Cloud API)') }}</h4>
                <form action="{{ route('admin.settings.quick-delivery.escalation-providers.save', 'whatsapp') }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Phone number ID') }}</label>
                        <input type="text" name="phone_number_id" class="form-control" value="{{ old('phone_number_id', $whatsapp['phone_number_id']) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Access token') }}</label>
                        <input type="password" name="access_token" class="form-control" autocomplete="new-password" placeholder="{{ $whatsapp['access_token_is_set'] ? '••••••••' : '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Template name') }}</label>
                        <input type="text" name="template_name" class="form-control" value="{{ old('template_name', $whatsapp['template_name']) }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Template language') }}</label>
                        <input type="text" name="template_language" class="form-control" value="{{ old('template_language', $whatsapp['template_language']) }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('API version') }}</label>
                        <input type="text" name="api_version" class="form-control" value="{{ old('api_version', $whatsapp['api_version']) }}">
                    </div>
                    <div class="col-12 d-flex justify-content-between align-items-center">
                        <label class="d-flex align-items-center gap-2 mb-0">
                            <input type="checkbox" name="status" value="1" {{ $whatsapp['status'] ? 'checked' : '' }}>
                            {{ translate('Enabled') }}
                        </label>
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h4 class="mb-3">{{ translate('Voice call (Twilio)') }}</h4>
                <form action="{{ route('admin.settings.quick-delivery.escalation-providers.save', 'voice') }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">{{ translate('Account SID') }}</label>
                        <input type="text" name="account_sid" class="form-control" value="{{ old('account_sid', $voice['account_sid']) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ translate('Auth token') }}</label>
                        <input type="password" name="auth_token" class="form-control" autocomplete="new-password" placeholder="{{ $voice['auth_token_is_set'] ? '••••••••' : '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('From number') }}</label>
                        <input type="text" name="from_number" class="form-control" value="{{ old('from_number', $voice['from_number']) }}" placeholder="+14155550100">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Language') }}</label>
                        <input type="text" name="language" class="form-control" value="{{ old('language', $voice['language']) }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">{{ translate('Spoken message (use :order for the order number)') }}</label>
                        <input type="text" name="message" class="form-control" value="{{ old('message', $voice['message']) }}">
                    </div>
                    <div class="col-12 d-flex justify-content-between align-items-center">
                        <label class="d-flex align-items-center gap-2 mb-0">
                            <input type="checkbox" name="status" value="1" {{ $voice['status'] ? 'checked' : '' }}>
                            {{ translate('Enabled') }}
                        </label>
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

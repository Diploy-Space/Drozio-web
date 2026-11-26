@extends('layouts.admin.app')

@section('title', translate('Webhook Events'))

@section('content')
    <div class="content container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h1 mb-0">{{ $event->provider }} - {{ $event->event_type ?? $event->event_id }}</h2>
            <a href="{{ route('admin.settings.platform.webhook-events.index') }}" class="btn btn--secondary">{{ translate('Back') }}</a>
        </div>
        <div class="card mb-3">
            <div class="card-body row g-3">
                <div class="col-md-4"><strong>{{ translate('Event ID') }}:</strong> {{ $event->event_id }}</div>
                <div class="col-md-4"><strong>{{ translate('Status') }}:</strong> {{ translate(ucfirst($event->status)) }}</div>
                <div class="col-md-4"><strong>{{ translate('Attempts') }}:</strong> {{ $event->attempts }}</div>
                <div class="col-md-4"><strong>{{ translate('Signature') }}:</strong> {{ $event->signature_valid ? translate('Valid') : translate('Invalid') }}</div>
                <div class="col-md-4"><strong>{{ translate('Received At') }}:</strong> {{ $event->received_at?->format('d M Y H:i:s') }} UTC</div>
                <div class="col-md-4"><strong>{{ translate('Processed At') }}:</strong> {{ $event->processed_at?->format('d M Y H:i:s') ?? '-' }}</div>
                @if ($event->error_message)
                    <div class="col-12 text-danger"><strong>{{ translate('Error') }}:</strong> {{ $event->error_message }}</div>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-body">
                <h4 class="mb-3">{{ translate('Payload') }}</h4>
                <pre class="mb-0">{{ json_encode(json_decode((string) $event->payload, true) ?? $event->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
            </div>
        </div>
    </div>
@endsection

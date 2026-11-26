@extends('layouts.admin.app')

@section('title', translate('Webhook Events'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Platform Controls') }}</h2>
        </div>
        @include('admin-views.platform._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by event ID or type') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="provider" class="form-control">
                            <option value="">{{ translate('All Providers') }}</option>
                            @foreach (config('drojio.providers') as $key => $label)
                                <option value="{{ $key }}" {{ ($filters['provider'] ?? null) === $key ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            @foreach (['received', 'processed', 'failed', 'ignored'] as $status)
                                <option value="{{ $status }}" {{ ($filters['status'] ?? null) === $status ? 'selected' : '' }}>{{ translate(ucfirst($status)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                        <a href="{{ url()->current() }}" class="btn btn-outline-secondary">{{ translate('Reset') }}</a>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Received At') }}</th>
                                <th>{{ translate('Provider') }}</th>
                                <th>{{ translate('Event Type') }}</th>
                                <th>{{ translate('Event ID') }}</th>
                                <th>{{ translate('Signature') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Attempts') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($events as $event)
                                <tr>
                                    <td>{{ $event->received_at?->format('d M Y H:i:s') }} UTC</td>
                                    <td>{{ $event->provider }}</td>
                                    <td>{{ $event->event_type ?? '-' }}</td>
                                    <td><small>{{ $event->event_id }}</small></td>
                                    <td>
                                        <span class="badge badge-soft-{{ $event->signature_valid ? 'success' : 'danger' }}">
                                            {{ $event->signature_valid ? translate('Valid') : translate('Invalid') }}
                                        </span>
                                    </td>
                                    <td>{{ translate(ucfirst($event->status)) }}</td>
                                    <td>{{ $event->attempts }}</td>
                                    <td><a class="btn btn-sm btn-outline--primary" href="{{ route('admin.settings.platform.webhook-events.show', $event->id) }}">{{ translate('View') }}</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $events->links() }}</div>
            </div>
        </div>
    </div>
@endsection

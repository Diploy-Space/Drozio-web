@extends('layouts.admin.app')

@section('title', translate('Audit Logs'))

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
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by action, subject or ID') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="action" class="form-control">
                            <option value="">{{ translate('All Actions') }}</option>
                            @foreach ($actions as $action)
                                <option value="{{ $action }}" {{ ($filters['action'] ?? null) === $action ? 'selected' : '' }}>{{ $action }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="actor_type" class="form-control">
                            <option value="">{{ translate('All Actors') }}</option>
                            @foreach (['admin', 'vendor', 'customer', 'delivery_man', 'system'] as $actor)
                                <option value="{{ $actor }}" {{ ($filters['actor_type'] ?? null) === $actor ? 'selected' : '' }}>{{ $actor }}</option>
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
                                <th>{{ translate('Date') }}</th>
                                <th>{{ translate('Action') }}</th>
                                <th>{{ translate('Actor') }}</th>
                                <th>{{ translate('Subject') }}</th>
                                <th>{{ translate('Changes') }}</th>
                                <th>{{ translate('IP Address') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($logs as $log)
                                <tr>
                                    <td>{{ $log->created_at?->format('d M Y H:i:s') }} UTC</td>
                                    <td><code>{{ $log->action }}</code></td>
                                    <td>{{ $log->actor_type }}{{ $log->actor_id ? ' #'.$log->actor_id : '' }}</td>
                                    <td>{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '-' }}</td>
                                    <td>
                                        @if ($log->old_values || $log->new_values)
                                            <small class="text-muted d-block">{{ json_encode($log->old_values) }}</small>
                                            <small class="d-block">{{ json_encode($log->new_values) }}</small>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $log->ip_address ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $logs->links() }}</div>
            </div>
        </div>
    </div>
@endsection

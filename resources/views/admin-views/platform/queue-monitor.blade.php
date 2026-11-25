@extends('layouts.admin.app')

@section('title', translate('Queue Monitor'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Platform Controls') }}</h2>
        </div>
        @include('admin-views.platform._menu')

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ translate('Pending Jobs') }}</h4>
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Queue') }}</th>
                                <th>{{ translate('Pending') }}</th>
                                <th>{{ translate('Retried') }}</th>
                                <th>{{ translate('Oldest Job Age') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($queues as $queue)
                                <tr>
                                    <td>{{ $queue['queue'] }}</td>
                                    <td>{{ $queue['pending'] }}</td>
                                    <td>{{ $queue['retried'] }}</td>
                                    <td>{{ gmdate('H:i:s', $queue['oldest_age_seconds']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ translate('Provider Health') }}</h4>
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Provider') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Events (24h)') }}</th>
                                <th>{{ translate('Failed (24h)') }}</th>
                                <th>{{ translate('Invalid Signatures (24h)') }}</th>
                                <th>{{ translate('Last Event') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($providers as $provider)
                                <tr>
                                    <td>{{ $provider['label'] }}</td>
                                    <td>
                                        <span class="badge badge-soft-{{ ['healthy' => 'success', 'degraded' => 'danger', 'idle' => 'secondary'][$provider['status']] }}">{{ translate(ucfirst($provider['status'])) }}</span>
                                    </td>
                                    <td>{{ $provider['events_24h'] }}</td>
                                    <td>{{ $provider['failed_24h'] }}</td>
                                    <td>{{ $provider['invalid_signature_24h'] }}</td>
                                    <td>{{ $provider['last_received_at']?->format('d M Y H:i:s') ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h4 class="mb-0">{{ translate('Failed Jobs') }} <span class="badge badge-info text-bg-info">{{ $failedCount }}</span></h4>
                    @if ($failedCount > 0)
                        <form action="{{ route('admin.settings.platform.queue-monitor.retry-all') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-sm btn--primary">{{ translate('Retry All') }}</button>
                        </form>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Job') }}</th>
                                <th>{{ translate('Queue') }}</th>
                                <th>{{ translate('Error') }}</th>
                                <th>{{ translate('Failed At') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($failedJobs as $job)
                                <tr>
                                    <td>{{ $queueMonitor->displayName($job->payload) }}</td>
                                    <td>{{ $job->queue }}</td>
                                    <td><small>{{ \Illuminate\Support\Str::limit(strtok($job->exception, "\n"), 120) }}</small></td>
                                    <td>{{ $job->failed_at }}</td>
                                    <td class="d-flex gap-2">
                                        <form action="{{ route('admin.settings.platform.queue-monitor.retry') }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="uuid" value="{{ $job->uuid }}">
                                            <button type="submit" class="btn btn-sm btn-outline--primary">{{ translate('Retry') }}</button>
                                        </form>
                                        <form action="{{ route('admin.settings.platform.queue-monitor.delete') }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="uuid" value="{{ $job->uuid }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Delete') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $failedJobs->links() }}</div>
            </div>
        </div>
    </div>
@endsection

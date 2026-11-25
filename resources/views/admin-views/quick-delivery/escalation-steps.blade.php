@extends('layouts.admin.app')

@section('title', translate('Escalation Steps'))

@section('content')
    @php($step = $editing)
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Quick Delivery') }}</h2>
        </div>
        @include('admin-views.quick-delivery._menu')

        <div class="bg-info bg-opacity-10 fs-12 px-12 py-10 text-dark rounded-8 mb-3">
            {{ translate('Each step runs when a quick order has been waiting for the vendor longer than the delay. Escalation runs only while the Quick escalation feature flag is enabled. Auto cancel releases the reserved stock and flags paid orders for refund.') }}
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ $step ? translate('Edit Escalation Step') : translate('Add Escalation Step') }}</h4>
                <form action="{{ route('admin.settings.quick-delivery.escalation-steps.save', $step?->id) }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Channel') }}</label>
                        <select name="channel" class="form-control" required>
                            @foreach ($channels as $channel)
                                <option value="{{ $channel }}" {{ old('channel', $step?->channel) === $channel ? 'selected' : '' }}>{{ translate(ucwords(str_replace('_', ' ', $channel))) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Delay (seconds)') }}</label>
                        <input type="number" min="10" max="86400" name="delay_seconds" class="form-control" value="{{ old('delay_seconds', $step?->delay_seconds ?? 60) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Maximum attempts') }}</label>
                        <input type="number" min="1" max="10" name="max_attempts" class="form-control" value="{{ old('max_attempts', $step?->max_attempts ?? 1) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Retry interval (seconds)') }}</label>
                        <input type="number" min="0" max="3600" name="retry_interval_seconds" class="form-control" value="{{ old('retry_interval_seconds', $step?->retry_interval_seconds ?? 30) }}" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <label class="d-flex align-items-center gap-2 mb-2">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $step?->is_active ?? true) ? 'checked' : '' }}>
                            {{ translate('Active') }}
                        </label>
                    </div>
                    <div class="col-12 d-flex gap-2 justify-content-end">
                        @if ($step)
                            <a href="{{ route('admin.settings.quick-delivery.escalation-steps.index') }}" class="btn btn-outline-secondary">{{ translate('Cancel') }}</a>
                        @endif
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Channel') }}</th>
                                <th>{{ translate('Delay (seconds)') }}</th>
                                <th>{{ translate('Maximum attempts') }}</th>
                                <th>{{ translate('Retry interval (seconds)') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($steps as $item)
                                <tr>
                                    <td>{{ translate(ucwords(str_replace('_', ' ', $item->channel))) }}</td>
                                    <td>{{ $item->delay_seconds }}</td>
                                    <td>{{ $item->max_attempts }}</td>
                                    <td>{{ $item->retry_interval_seconds }}</td>
                                    <td>{{ $item->is_active ? translate('Active') : translate('Inactive') }}</td>
                                    <td class="d-flex gap-2">
                                        <a href="{{ route('admin.settings.quick-delivery.escalation-steps.index', ['edit' => $item->id]) }}" class="btn btn-sm btn-outline--primary">{{ translate('Edit') }}</a>
                                        <form action="{{ route('admin.settings.quick-delivery.escalation-steps.delete', $item->id) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Delete') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

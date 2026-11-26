@extends('layouts.admin.app')

@section('title', translate('Creator Settings'))

@section('content')
    @php($campaign = $editing)
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Creator Commerce') }}</h2>
        </div>
        @include('admin-views.creator._menu')

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ translate('Commission and content rules') }}</h4>
                <form action="{{ route('admin.settings.creator.settings.save') }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Commission hold (days)') }}</label>
                        <input type="number" min="0" max="365" name="hold_days" class="form-control" value="{{ old('hold_days', $settings['hold_days']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Attribution window (days)') }}</label>
                        <input type="number" min="1" max="90" name="attribution_window_days" class="form-control" value="{{ old('attribution_window_days', $settings['attribution_window_days']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Maximum commission rate (%)') }}</label>
                        <input type="number" step="0.01" min="0" max="100" name="max_affiliate_rate" class="form-control" value="{{ old('max_affiliate_rate', $settings['max_affiliate_rate']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Minimum payout') }}</label>
                        <input type="number" step="0.01" min="0" name="min_payout_amount" class="form-control" value="{{ old('min_payout_amount', $settings['min_payout_amount']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Maximum video size (MB)') }}</label>
                        <input type="number" min="1" max="500" name="max_reel_mb" class="form-control" value="{{ old('max_reel_mb', $settings['max_reel_mb']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Maximum video length (seconds)') }}</label>
                        <input type="number" min="5" max="600" name="max_reel_seconds" class="form-control" value="{{ old('max_reel_seconds', $settings['max_reel_seconds']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Maximum tagged products per reel') }}</label>
                        <input type="number" min="1" max="20" name="max_tags_per_reel" class="form-control" value="{{ old('max_tags_per_reel', $settings['max_tags_per_reel']) }}" required>
                    </div>
                    <div class="col-md-3 d-flex flex-column justify-content-end">
                        <label class="d-flex align-items-center gap-2 mb-1">
                            <input type="checkbox" name="auto_approve_creators" value="1" {{ $settings['auto_approve_creators'] ? 'checked' : '' }}>
                            {{ translate('Approve creators automatically') }}
                        </label>
                        <label class="d-flex align-items-center gap-2 mb-1">
                            <input type="checkbox" name="auto_approve_reels" value="1" {{ $settings['auto_approve_reels'] ? 'checked' : '' }}>
                            {{ translate('Publish reels without moderation') }}
                        </label>
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ $campaign ? translate('Edit Campaign') : translate('Add Campaign') }}</h4>
                <form action="{{ route('admin.settings.creator.settings.campaigns.save', $campaign?->id) }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">{{ translate('Campaign name') }}</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name', $campaign?->name) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Bonus rate (%)') }}</label>
                        <input type="number" step="0.01" min="0" max="50" name="bonus_rate_percent" class="form-control" value="{{ old('bonus_rate_percent', $campaign?->bonus_rate_percent ?? 0) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Starts at') }}</label>
                        <input type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', $campaign?->starts_at?->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Ends at') }}</label>
                        <input type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at', $campaign?->ends_at?->format('Y-m-d\TH:i')) }}" required>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label">{{ translate('Description') }}</label>
                        <input type="text" name="description" maxlength="500" class="form-control" value="{{ old('description', $campaign?->description) }}">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <label class="d-flex align-items-center gap-2 mb-2">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $campaign?->is_active ?? true) ? 'checked' : '' }}>
                            {{ translate('Active') }}
                        </label>
                    </div>
                    <div class="col-12 d-flex gap-2 justify-content-end">
                        @if ($campaign)
                            <a href="{{ route('admin.settings.creator.settings.index') }}" class="btn btn-outline-secondary">{{ translate('Cancel') }}</a>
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
                                <th>{{ translate('Campaign name') }}</th>
                                <th>{{ translate('Bonus rate (%)') }}</th>
                                <th>{{ translate('Period') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($campaigns as $item)
                                <tr>
                                    <td>{{ $item->name }}</td>
                                    <td>{{ $item->bonus_rate_percent }}</td>
                                    <td>{{ $item->starts_at?->format('d M Y H:i') }} - {{ $item->ends_at?->format('d M Y H:i') }} UTC</td>
                                    <td>{{ $item->is_active ? translate('Active') : translate('Inactive') }}</td>
                                    <td class="d-flex gap-2">
                                        <a href="{{ route('admin.settings.creator.settings.index', ['edit' => $item->id]) }}" class="btn btn-sm btn-outline--primary">{{ translate('Edit') }}</a>
                                        <form action="{{ route('admin.settings.creator.settings.campaigns.delete', $item->id) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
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
            </div>
        </div>
    </div>
@endsection

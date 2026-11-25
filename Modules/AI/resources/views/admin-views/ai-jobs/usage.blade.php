@extends('layouts.admin.app')

@section('title', translate('AI Usage and Credits'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                <i class="fi fi-sr-microchip-ai text-primary d-flex"></i>
                {{ translate('AI Setup') }}
            </h2>
        </div>

        @include('ai::admin-views.ai-setting._ai-setup-menu')

        <div class="card card-body mb-3">
            <h4 class="mb-3">{{ translate('Grant extra credits') }}</h4>
            <form action="{{ route('admin.settings.third-party.ai-setting.ai-jobs.usage.grant') }}" method="POST" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-3">
                    <label class="form-label">{{ translate('Vendor ID') }}</label>
                    <input type="number" min="1" name="seller_id" class="form-control" value="{{ old('seller_id', $sellerId) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ translate('Credits') }}</label>
                    <input type="number" min="1" name="credits" class="form-control" value="{{ old('credits') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Note') }}</label>
                    <input type="text" name="note" maxlength="255" class="form-control" value="{{ old('note') }}">
                </div>
                <div class="col-md-2 text-end">
                    <button type="submit" class="btn btn--primary">{{ translate('Grant') }}</button>
                </div>
            </form>
        </div>

        <div class="card card-body">
            <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                <div class="col-md-3">
                    <input type="number" min="1" name="seller_id" value="{{ $sellerId }}" class="form-control" placeholder="{{ translate('Filter by vendor ID') }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                    <a href="{{ url()->current() }}" class="btn btn-outline-secondary">{{ translate('Reset') }}</a>
                </div>
            </form>

            @if ($balance)
                <div class="mb-3 fs-14">
                    {{ translate('This month') }}:
                    <strong>{{ $balance['used'] }}</strong> / {{ $balance['allowance'] }} {{ translate('credits used') }},
                    <strong>{{ $balance['remaining'] }}</strong> {{ translate('remaining') }}
                </div>
            @endif

            <div class="table-responsive">
                <table class="table table-hover table-borderless align-middle">
                    <thead class="text-capitalize">
                        <tr>
                            <th>{{ translate('Date') }}</th>
                            <th>{{ translate('Vendor') }}</th>
                            <th>{{ translate('Job') }}</th>
                            <th>{{ translate('Type') }}</th>
                            <th>{{ translate('Entry') }}</th>
                            <th>{{ translate('Credits') }}</th>
                            <th>{{ translate('Cost') }}</th>
                            <th>{{ translate('Note') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($entries as $entry)
                            <tr>
                                <td>{{ $entry->created_at?->format('d M Y H:i:s') }} UTC</td>
                                <td>#{{ $entry->seller_id }}</td>
                                <td>{{ $entry->job_id ? '#'.$entry->job_id : '-' }}</td>
                                <td>{{ $entry->kind }}</td>
                                <td>{{ translate(ucfirst($entry->entry_type)) }}</td>
                                <td>{{ $entry->credits }}</td>
                                <td>{{ $entry->cost_amount }} {{ $entry->currency }}</td>
                                <td><small>{{ $entry->note ?? '-' }}</small></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-end mt-3">{{ $entries->links() }}</div>
        </div>
    </div>
@endsection

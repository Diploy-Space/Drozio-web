@extends('layouts.admin.app')

@section('title', translate('Quick Riders'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Quick Delivery') }}</h2>
        </div>
        @include('admin-views.quick-delivery._menu')

        <div class="bg-info bg-opacity-10 fs-12 px-12 py-10 text-dark rounded-8 mb-3">
            {{ translate('Only active riders switched on here, who are online with a recent location, receive quick delivery offers. Capacity is the number of quick deliveries a rider can hold at once.') }}
        </div>

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-5">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by name or phone') }}">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                    </div>
                </form>
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Rider') }}</th>
                                <th>{{ translate('Phone') }}</th>
                                <th>{{ translate('Online') }}</th>
                                <th>{{ translate('Last location') }}</th>
                                <th>{{ translate('Active tasks') }}</th>
                                <th>{{ translate('Quick delivery') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($riders as $rider)
                                <tr>
                                    <td>{{ $rider->f_name }} {{ $rider->l_name }}</td>
                                    <td>{{ $rider->phone }}</td>
                                    <td>{{ $rider->is_online ? translate('Yes') : translate('No') }}</td>
                                    <td>
                                        @if ($rider->last_location_at)
                                            <a href="https://www.google.com/maps?q={{ $rider->last_latitude }},{{ $rider->last_longitude }}" target="_blank" rel="noopener">{{ $rider->last_location_at }} UTC</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $activeCounts[$rider->id] ?? 0 }}</td>
                                    <td>
                                        <form action="{{ route('admin.settings.quick-delivery.riders.save', $rider->id) }}" method="POST" class="d-flex align-items-center gap-2">
                                            @csrf
                                            <label class="d-flex align-items-center gap-1 mb-0">
                                                <input type="checkbox" name="quick_enabled" value="1" {{ $rider->quick_enabled ? 'checked' : '' }}>
                                                {{ translate('Enabled') }}
                                            </label>
                                            <input type="number" name="quick_capacity" min="1" max="5" value="{{ $rider->quick_capacity }}" class="form-control form-control-sm" style="width:70px">
                                            <button type="submit" class="btn btn-sm btn--primary">{{ translate('Save') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $riders->links() }}</div>
            </div>
        </div>
    </div>
@endsection

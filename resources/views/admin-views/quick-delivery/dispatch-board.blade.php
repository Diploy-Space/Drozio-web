@extends('layouts.admin.app')

@section('title', translate('Dispatch Board'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Quick Delivery') }}</h2>
        </div>
        @include('admin-views.quick-delivery._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by order number') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            @foreach ($statuses as $item)
                                <option value="{{ $item }}" {{ $status === $item ? 'selected' : '' }}>{{ translate(ucwords(str_replace('_', ' ', $item))) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                        <a href="{{ url()->current() }}" class="btn btn-outline-secondary">{{ translate('Reset') }}</a>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Order') }}</th>
                                <th>{{ translate('Store') }}</th>
                                <th>{{ translate('Rider') }}</th>
                                <th>{{ translate('Attempt') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Offered at') }}</th>
                                <th>{{ translate('Live location') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($assignments as $assignment)
                                @php($location = $locations[$assignment->id] ?? null)
                                <tr>
                                    <td>#{{ $assignment->order_id }}</td>
                                    <td>{{ $assignment->orderMeta?->quickStore?->shop?->name }}</td>
                                    <td>{{ $assignment->rider?->f_name }} {{ $assignment->rider?->l_name }}</td>
                                    <td>{{ $assignment->sequence }}</td>
                                    <td>{{ translate(ucwords(str_replace('_', ' ', $assignment->status))) }}</td>
                                    <td>{{ $assignment->offered_at?->format('d M Y H:i:s') }} UTC</td>
                                    <td>
                                        @if ($location)
                                            <a href="https://www.google.com/maps?q={{ $location->latitude }},{{ $location->longitude }}" target="_blank" rel="noopener">{{ $location->recorded_at?->format('H:i:s') }} UTC</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>
                                        @if (in_array($assignment->status, ['offered', 'accepted'], true))
                                            <form action="{{ route('admin.settings.quick-delivery.dispatch-board.release', $assignment->id) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Release rider') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $assignments->links() }}</div>
            </div>
        </div>
    </div>
@endsection

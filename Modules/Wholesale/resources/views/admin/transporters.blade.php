@extends('layouts.admin.app')

@section('title', translate('Transporters'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Wholesale Fulfilment') }}</h2>
        </div>
        @include('wholesale::admin._menu')

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ $editing ? translate('Edit Transporter') : translate('Add Transporter') }}</h4>
                <form action="{{ route('admin.wholesale.fulfilment.transporters.save', $editing?->id) }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Transporter name') }}</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name', $editing?->name) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Phone') }}</label>
                        <input type="text" name="phone" class="form-control" value="{{ old('phone', $editing?->phone) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('GST number') }}</label>
                        <input type="text" name="gst_number" class="form-control" value="{{ old('gst_number', $editing?->gst_number) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Coverage') }}</label>
                        <input type="text" name="coverage" class="form-control" value="{{ old('coverage', $editing?->coverage) }}">
                    </div>
                    <div class="col-12 d-flex gap-2 justify-content-end">
                        @if ($editing)
                            <a href="{{ route('admin.wholesale.fulfilment.transporters.index') }}" class="btn btn-outline-secondary">{{ translate('Cancel') }}</a>
                        @endif
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by transporter name') }}">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Transporter name') }}</th>
                                <th>{{ translate('Phone') }}</th>
                                <th>{{ translate('GST number') }}</th>
                                <th>{{ translate('Coverage') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transporters as $item)
                                <tr>
                                    <td>{{ $item->name }}</td>
                                    <td>{{ $item->phone ?? '-' }}</td>
                                    <td>{{ $item->gst_number ?? '-' }}</td>
                                    <td>{{ $item->coverage ?? '-' }}</td>
                                    <td>{{ $item->is_active ? translate('Active') : translate('Inactive') }}</td>
                                    <td class="d-flex gap-2">
                                        <a href="{{ route('admin.wholesale.fulfilment.transporters.index', ['edit' => $item->id]) }}" class="btn btn-sm btn-outline--primary">{{ translate('Edit') }}</a>
                                        <form action="{{ route('admin.wholesale.fulfilment.transporters.toggle', $item->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ $item->is_active ? translate('Deactivate') : translate('Activate') }}</button>
                                        </form>
                                        <form action="{{ route('admin.wholesale.fulfilment.transporters.delete', $item->id) }}" method="POST">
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
                <div class="d-flex justify-content-end mt-3">{{ $transporters->links() }}</div>
            </div>
        </div>
    </div>
@endsection

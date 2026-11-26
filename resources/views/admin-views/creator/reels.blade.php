@extends('layouts.admin.app')

@section('title', translate('Reels Moderation'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Creator Commerce') }}</h2>
        </div>
        @include('admin-views.creator._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by caption or creator') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            @foreach (['pending', 'approved', 'rejected', 'removed'] as $item)
                                <option value="{{ $item }}" {{ $status === $item ? 'selected' : '' }}>{{ translate(ucfirst($item)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Reel') }}</th>
                                <th>{{ translate('Creator') }}</th>
                                <th>{{ translate('Caption') }}</th>
                                <th>{{ translate('Length') }}</th>
                                <th>{{ translate('Uploaded') }}</th>
                                <th>{{ translate('Preview') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($reels as $reel)
                                <tr>
                                    <td>#{{ $reel->id }}</td>
                                    <td>{{ '@'.$reel->creator?->handle }}</td>
                                    <td>{{ \Illuminate\Support\Str::limit($reel->caption, 80) }}</td>
                                    <td>{{ $reel->duration_seconds }}s</td>
                                    <td>{{ $reel->created_at?->format('d M Y H:i') }} UTC</td>
                                    <td><a href="{{ route('admin.settings.creator.reels.preview', [$reel->id, 'video']) }}" target="_blank" rel="noopener">{{ translate('Watch') }}</a></td>
                                    <td>
                                        @if ($reel->status !== 'approved' && $reel->status !== 'removed')
                                            <form action="{{ route('admin.settings.creator.reels.approve', $reel->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success">{{ translate('Approve') }}</button>
                                            </form>
                                        @endif
                                        @if ($reel->status === 'pending')
                                            <form action="{{ route('admin.settings.creator.reels.reject', $reel->id) }}" method="POST" class="d-inline-flex gap-1">
                                                @csrf
                                                <input type="text" name="reason" required minlength="3" class="form-control form-control-sm" placeholder="{{ translate('Reason') }}" style="width:150px">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Reject') }}</button>
                                            </form>
                                        @endif
                                        @if ($reel->status === 'approved')
                                            <form action="{{ route('admin.settings.creator.reels.remove', $reel->id) }}" method="POST" class="d-inline-flex gap-1">
                                                @csrf
                                                <input type="text" name="reason" required minlength="3" class="form-control form-control-sm" placeholder="{{ translate('Reason') }}" style="width:150px">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">{{ translate('Remove') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $reels->links() }}</div>
            </div>
        </div>
    </div>
@endsection

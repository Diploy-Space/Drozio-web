@extends('layouts.admin.app')

@section('title', $grn->grn_number)

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0">{{ $grn->grn_number }}</h2>
            <p class="mb-0">#{{ $grn->order_id }} &middot; {{ translate(ucfirst($grn->status)) }}</p>
        </div>
        @include('wholesale::admin._menu')

        <div class="card mb-3">
            <div class="card-body">
                <p class="mb-1">{{ translate('Receiver') }}: {{ $grn->receiver_name }} ({{ $grn->receiver_phone }})</p>
                @if ($grn->remarks)
                    <p class="mb-1">{{ $grn->remarks }}</p>
                @endif
                <div class="table-responsive">
                    <table class="table table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Order line') }}</th>
                                <th>{{ translate('Dispatched') }}</th>
                                <th>{{ translate('Received') }}</th>
                                <th>{{ translate('Accepted') }}</th>
                                <th>{{ translate('Shortage') }}</th>
                                <th>{{ translate('Damaged') }}</th>
                                <th>{{ translate('Rejected') }}</th>
                                <th>{{ translate('Remarks') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($grn->items as $item)
                                <tr>
                                    <td>{{ $item->order_detail_id }}</td>
                                    <td>{{ $item->dispatched_qty }}</td>
                                    <td>{{ $item->received_qty }}</td>
                                    <td>{{ $item->accepted_qty }}</td>
                                    <td>{{ $item->shortage_qty }}</td>
                                    <td>{{ $item->damaged_qty }}</td>
                                    <td>{{ $item->rejected_qty }}</td>
                                    <td>{{ $item->remarks }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @foreach ($grn->attachments as $file)
                    <a href="{{ route('admin.wholesale.fulfilment.grns.attachment', [$grn->id, $file->id]) }}" target="_blank" rel="noopener" class="me-3">{{ $file->original_name }}</a>
                @endforeach
            </div>
        </div>

        @if ($grn->status === 'submitted')
            <div class="card mb-3">
                <div class="card-body">
                    <form action="{{ route('admin.wholesale.fulfilment.grns.verify', $grn->id) }}" method="POST" class="row g-3">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label">{{ translate('Verification note') }}</label>
                            <input type="text" name="note" maxlength="500" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">{{ translate('Refund or credit reference') }}</label>
                            <input type="text" name="adjustment_reference" maxlength="80" class="form-control">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn--primary">{{ translate('Verify') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @foreach ($grn->disputes as $dispute)
            <div class="card mb-3">
                <div class="card-body">
                    <h4>{{ translate('Dispute') }} &middot; {{ translate(ucfirst($dispute->status)) }}</h4>
                    <p>{{ $dispute->reason }}</p>
                    @if ($dispute->status === 'open')
                        <form action="{{ route('admin.wholesale.fulfilment.grns.resolve', $grn->id) }}" method="POST" class="row g-3">
                            @csrf
                            <div class="col-md-2">
                                <label class="form-label">{{ translate('Decision') }}</label>
                                <select name="decision" class="form-control">
                                    <option value="uphold">{{ translate('Uphold') }}</option>
                                    <option value="reject">{{ translate('Reject') }}</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">{{ translate('Resolution note') }}</label>
                                <input type="text" name="note" required minlength="3" maxlength="500" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">{{ translate('Refund or credit reference') }}</label>
                                <input type="text" name="adjustment_reference" maxlength="80" class="form-control">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn--primary">{{ translate('Resolve') }}</button>
                            </div>
                        </form>
                    @else
                        <p class="mb-0 text-muted">{{ $dispute->resolution_note }} {{ $dispute->adjustment_reference }}</p>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endsection

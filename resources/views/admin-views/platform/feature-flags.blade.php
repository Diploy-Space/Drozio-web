@extends('layouts.admin.app')

@section('title', translate('Feature Flags'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Platform Controls') }}</h2>
        </div>
        @include('admin-views.platform._menu')

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Feature') }}</th>
                                <th>{{ translate('Key') }}</th>
                                <th>{{ translate('Updated') }}</th>
                                <th class="text-center">{{ translate('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($flags as $flag)
                                <tr>
                                    <td>{{ $flag->label }}</td>
                                    <td><code>{{ $flag->flag_key }}</code></td>
                                    <td>{{ $flag->updated_at?->format('d M Y H:i') }} UTC</td>
                                    <td class="text-center">
                                        <form action="{{ route('admin.settings.platform.feature-flags.status', $flag->id) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="status" value="{{ $flag->is_enabled ? 0 : 1 }}">
                                            <button type="submit" class="btn btn-sm {{ $flag->is_enabled ? 'btn-success' : 'btn-outline-secondary' }}">
                                                {{ $flag->is_enabled ? translate('Enabled') : translate('Disabled') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

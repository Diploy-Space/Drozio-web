@extends('layouts.admin.app')

@section('title', translate('Image Provider'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                <i class="fi fi-sr-microchip-ai text-primary d-flex"></i>
                {{ translate('AI Setup') }}
            </h2>
        </div>

        @include('ai::admin-views.ai-setting._ai-setup-menu')

        <div class="bg-info bg-opacity-10 fs-12 px-12 py-10 text-dark rounded-8 mb-3">
            {{ translate('The key is encrypted and never shown again once saved. Leave it blank to keep the stored one. Image enhancement stays unavailable to vendors until a provider is active and the AI product image enhancement feature flag is on.') }}
        </div>

        <div class="card card-body">
            <form action="{{ route('admin.settings.third-party.ai-setting.ai-jobs.provider.save') }}" method="POST" class="row g-3">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Provider') }}</label>
                    <select name="driver" class="form-control" required>
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver }}">{{ $driver === 'openai_images' ? translate('OpenAI image editing') : $driver }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Model') }}</label>
                    <input type="text" name="model" class="form-control" value="{{ old('model', $config?->model ?? 'gpt-image-1') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('API key') }}</label>
                    <input type="password" name="api_key" class="form-control" autocomplete="new-password" placeholder="{{ $hasKey ? '••••••••' : '' }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ translate('Cost per job') }}</label>
                    <input type="number" step="0.0001" min="0" name="cost_per_job" class="form-control" value="{{ old('cost_per_job', $config?->cost_per_job ?? 0) }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ translate('Currency') }}</label>
                    <input type="text" name="currency" maxlength="3" class="form-control" value="{{ old('currency', $config?->currency ?? 'USD') }}" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ translate('Quality') }}</label>
                    <select name="quality" class="form-control">
                        @foreach (['low', 'medium', 'high'] as $quality)
                            <option value="{{ $quality }}" {{ ($config?->settings['quality'] ?? 'high') === $quality ? 'selected' : '' }}>{{ translate(ucfirst($quality)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <label class="d-flex align-items-center gap-2 mb-2">
                        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $config?->is_active) ? 'checked' : '' }}>
                        {{ translate('Active') }}
                    </label>
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

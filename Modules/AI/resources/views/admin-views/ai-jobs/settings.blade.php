@extends('layouts.admin.app')

@section('title', translate('AI Job Settings'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                <i class="fi fi-sr-microchip-ai text-primary d-flex"></i>
                {{ translate('AI Setup') }}
            </h2>
        </div>

        @include('ai::admin-views.ai-setting._ai-setup-menu')

        <div class="card card-body">
            <form action="{{ route('admin.settings.third-party.ai-setting.ai-jobs.settings.save') }}" method="POST" class="row g-3">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Monthly credits per vendor') }}</label>
                    <input type="number" min="0" name="monthly_credits" class="form-control" value="{{ old('monthly_credits', $settings['monthly_credits']) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Credits per image enhancement') }}</label>
                    <input type="number" min="0" name="image_job_credits" class="form-control" value="{{ old('image_job_credits', $settings['image_job_credits']) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Credits per smart catalogue draft') }}</label>
                    <input type="number" min="0" name="catalogue_job_credits" class="form-control" value="{{ old('catalogue_job_credits', $settings['catalogue_job_credits']) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Estimated cost per catalogue draft') }}</label>
                    <input type="number" step="0.0001" min="0" name="catalogue_job_cost" class="form-control" value="{{ old('catalogue_job_cost', $settings['catalogue_job_cost']) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Regenerations allowed per image job') }}</label>
                    <input type="number" min="0" max="20" name="max_regenerations" class="form-control" value="{{ old('max_regenerations', $settings['max_regenerations']) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Maximum upload size (MB)') }}</label>
                    <input type="number" min="1" max="20" name="max_image_mb" class="form-control" value="{{ old('max_image_mb', $settings['max_image_mb']) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ translate('Enhanced image size') }}</label>
                    <select name="image_output_size" class="form-control" required>
                        @foreach ($sizes as $size)
                            <option value="{{ $size }}" {{ old('image_output_size', $settings['image_output_size']) === $size ? 'selected' : '' }}>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

<div class="position-relative nav--tab-wrapper mb-4">
    <ul class="nav nav-pills nav--tab" id="pills-tab" role="tablist">
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/third-party/ai-setting') ?'active':'' }}"
               href="{{ route('admin.settings.third-party.ai-setting.index') }}">
                {{ translate('AI Configuration') }}
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/third-party/ai-setting/vendors-usage-limits') ?'active':'' }}"
               href="{{ route('admin.settings.third-party.ai-setting.vendors-usage-limits') }}">
                {{ translate('Setup AI Usage Limit For Vendors') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/third-party/ai-setting/ai-jobs/settings') ?'active':'' }}"
               href="{{ route('admin.settings.third-party.ai-setting.ai-jobs.settings') }}">
                {{ translate('AI Job Settings') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/third-party/ai-setting/ai-jobs/provider') ?'active':'' }}"
               href="{{ route('admin.settings.third-party.ai-setting.ai-jobs.provider') }}">
                {{ translate('Image Provider') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/third-party/ai-setting/ai-jobs/usage') ?'active':'' }}"
               href="{{ route('admin.settings.third-party.ai-setting.ai-jobs.usage') }}">
                {{ translate('AI Usage and Credits') }}
            </a>
        </li>
        @if (getCheckAddonPublishedStatus(moduleName: 'Auction'))
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/third-party/ai-setting/customers-usage-limits') ?'active':'' }}"
               href="{{ route('admin.settings.third-party.ai-setting.customers-usage-limits') }}">
                {{ translate('Setup AI Usage Limit For Customers') }}
            </a>
        </li>
        @endif
    </ul>
    <div class="nav--tab__prev">
        <button type="button" class="btn btn-circle border-0 bg-white text-primary">
            <i class="fi fi-sr-angle-left"></i>
        </button>
    </div>
    <div class="nav--tab__next">
        <button type="button" class="btn btn-circle border-0 bg-white text-primary">
            <i class="fi fi-sr-angle-right"></i>
        </button>
    </div>

</div>

<div class="position-relative nav--tab-wrapper mb-4">
    <ul class="nav nav-pills nav--tab">
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/platform/feature-flags*') ? 'active' : '' }}" href="{{ route('admin.settings.platform.feature-flags.index') }}">{{ translate('Feature Flags') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/platform/audit-logs*') ? 'active' : '' }}" href="{{ route('admin.settings.platform.audit-logs.index') }}">{{ translate('Audit Logs') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/platform/webhook-events*') ? 'active' : '' }}" href="{{ route('admin.settings.platform.webhook-events.index') }}">{{ translate('Webhook Events') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/platform/queue-monitor*') ? 'active' : '' }}" href="{{ route('admin.settings.platform.queue-monitor.index') }}">{{ translate('Queue Monitor') }}</a>
        </li>
    </ul>
</div>

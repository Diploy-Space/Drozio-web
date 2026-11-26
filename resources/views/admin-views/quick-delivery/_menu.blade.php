<div class="position-relative nav--tab-wrapper mb-4">
    <ul class="nav nav-pills nav--tab">
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/quick-delivery/zones*') ? 'active' : '' }}" href="{{ route('admin.settings.quick-delivery.zones.index') }}">{{ translate('Service Zones') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/quick-delivery/stores*') ? 'active' : '' }}" href="{{ route('admin.settings.quick-delivery.stores.index') }}">{{ translate('Quick Stores') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/quick-delivery/riders*') ? 'active' : '' }}" href="{{ route('admin.settings.quick-delivery.riders.index') }}">{{ translate('Quick Riders') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/quick-delivery/dispatch-board*') ? 'active' : '' }}" href="{{ route('admin.settings.quick-delivery.dispatch-board.index') }}">{{ translate('Dispatch Board') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/quick-delivery/escalation-steps*') ? 'active' : '' }}" href="{{ route('admin.settings.quick-delivery.escalation-steps.index') }}">{{ translate('Escalation Steps') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/quick-delivery/escalation-providers*') ? 'active' : '' }}" href="{{ route('admin.settings.quick-delivery.escalation-providers.index') }}">{{ translate('Escalation Providers') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/quick-delivery/escalation-history*') ? 'active' : '' }}" href="{{ route('admin.settings.quick-delivery.escalation-history.index') }}">{{ translate('Escalation History') }}</a>
        </li>
    </ul>
</div>

<div class="position-relative nav--tab-wrapper mb-4">
    <ul class="nav nav-pills nav--tab">
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/wholesale/fulfilment') ? 'active' : '' }}" href="{{ route('admin.wholesale.fulfilment.index') }}">{{ translate('Fulfilments') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/wholesale/fulfilment/transporters*') ? 'active' : '' }}" href="{{ route('admin.wholesale.fulfilment.transporters.index') }}">{{ translate('Transporters') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/wholesale/fulfilment/settings*') ? 'active' : '' }}" href="{{ route('admin.wholesale.fulfilment.settings.index') }}">{{ translate('Fulfilment Settings') }}</a>
        </li>
    </ul>
</div>

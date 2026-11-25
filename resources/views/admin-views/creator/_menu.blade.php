<div class="position-relative nav--tab-wrapper mb-4">
    <ul class="nav nav-pills nav--tab">
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/creator/creators*') ? 'active' : '' }}" href="{{ route('admin.settings.creator.creators.index') }}">{{ translate('Creators') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/creator/reels*') ? 'active' : '' }}" href="{{ route('admin.settings.creator.reels.index') }}">{{ translate('Reels Moderation') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/creator/payouts*') ? 'active' : '' }}" href="{{ route('admin.settings.creator.payouts.index') }}">{{ translate('Payouts') }}</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ Request::is('admin/settings/creator/settings*') ? 'active' : '' }}" href="{{ route('admin.settings.creator.settings.index') }}">{{ translate('Settings and Campaigns') }}</a>
        </li>
    </ul>
</div>

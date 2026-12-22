@php
    $siteBar = $siteBar ?? [];
    $siteMenus = $siteBar['menus'] ?? [];
    $siteAccount = $siteBar['account'] ?? [];
    $siteHomeUrl = $siteBar['home_url'] ?? url('/');
    $siteLoggedIn = (bool) ($siteAccount['logged_in'] ?? false);
    $siteLoginUrl = $siteAccount['login_url'] ?? url('/user/login');
    $siteRegisterUrl = $siteAccount['register_url'] ?? url('/user/register');
@endphp
<div class="it-sitebar" data-it-sitebar>
    <div class="it-sitebar-inner">
        <nav class="it-sitebar-menu" aria-label="主站导航">
            @forelse($siteMenus as $siteMenu)
                <a class="it-sitebar-link{{ !empty($siteMenu['active']) ? ' is-active' : '' }}"
                   href="{{ $siteMenu['url'] }}"
                   @if(!empty($siteMenu['active'])) aria-current="page" @endif>{{ $siteMenu['name'] }}</a>
            @empty
                <a class="it-sitebar-link" href="{{ $siteHomeUrl }}">主站首页</a>
            @endforelse
        </nav>
        <div class="it-sitebar-account">
            @if($siteLoggedIn)
                <div class="it-sitebar-user" data-it-sitebar-user>
                    <button type="button" class="it-sitebar-user-btn" data-it-sitebar-toggle aria-haspopup="true" aria-expanded="false" aria-label="账号菜单">
                        @if(!empty($siteAccount['avatar']))
                            <img class="it-sitebar-avatar" src="{{ $siteAccount['avatar'] }}" alt="{{ $siteAccount['name'] ?? '' }}" loading="lazy">
                        @else
                            <span class="it-sitebar-avatar" aria-hidden="true">{{ $siteAccount['initial'] ?? '用' }}</span>
                        @endif
                        <span class="it-sitebar-name">{{ $siteAccount['name'] ?? '用户' }}</span>
                        <i class="fa fa-angle-down it-sitebar-caret" aria-hidden="true"></i>
                    </button>
                    <div class="it-sitebar-panel" data-it-sitebar-panel hidden>
                        <div class="it-sitebar-panel-head">
                            @if(!empty($siteAccount['avatar']))
                                <img class="it-sitebar-avatar" src="{{ $siteAccount['avatar'] }}" alt="{{ $siteAccount['name'] ?? '' }}" loading="lazy">
                            @else
                                <span class="it-sitebar-avatar" aria-hidden="true">{{ $siteAccount['initial'] ?? '用' }}</span>
                            @endif
                            <div class="it-sitebar-panel-meta">
                                <div class="it-sitebar-panel-name">{{ $siteAccount['name'] ?? '用户' }}</div>
                                <span class="it-sitebar-panel-role">{{ $siteAccount['role'] ?? '会员' }}</span>
                            </div>
                        </div>
                        <a class="it-sitebar-panel-item" href="{{ $siteAccount['account_url'] ?? $siteHomeUrl }}">
                            <i class="fa fa-user-o" aria-hidden="true"></i>用户中心
                        </a>
                        <button type="button" class="it-sitebar-panel-item is-danger" data-it-sitebar-logout data-logout-url="{{ $siteAccount['logout_url'] ?? '' }}">
                            <i class="fa fa-sign-out" aria-hidden="true"></i>退出登录
                        </button>
                    </div>
                </div>
            @else
                <a class="it-sitebar-login" href="{{ $siteLoginUrl }}">登录</a>
                <a class="it-sitebar-register" href="{{ $siteRegisterUrl }}">注册</a>
            @endif
        </div>
    </div>
</div>
<script>
(function () {
    var bar = document.querySelector('[data-it-sitebar]');
    if (!bar) {
        return;
    }

    var user = bar.querySelector('[data-it-sitebar-user]');
    var toggle = bar.querySelector('[data-it-sitebar-toggle]');
    var panel = bar.querySelector('[data-it-sitebar-panel]');

    function closeAccount() {
        if (!user || !toggle || !panel) {
            return;
        }
        user.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        panel.hidden = true;
    }

    if (user && toggle && panel) {
        toggle.addEventListener('click', function (event) {
            event.stopPropagation();
            var willOpen = panel.hidden;
            panel.hidden = !willOpen;
            user.classList.toggle('is-open', willOpen);
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
        document.addEventListener('click', function (event) {
            if (!user.contains(event.target)) {
                closeAccount();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeAccount();
            }
        });
    }

    var logout = bar.querySelector('[data-it-sitebar-logout]');
    if (logout) {
        logout.addEventListener('click', function () {
            var url = logout.getAttribute('data-logout-url') || '';
            if (!url || logout.disabled) {
                return;
            }
            var tokenMeta = document.querySelector('meta[name="csrf-token"]');
            var token = tokenMeta ? tokenMeta.getAttribute('content') : '';
            logout.disabled = true;
            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token || ''
                }
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                window.location.reload();
            }).catch(function () {
                logout.disabled = false;
                window.alert('退出登录失败，请稍后重试');
            });
        });
    }
})();
</script>
<?php

declare(strict_types=1);

use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\Generator as BreadcrumbTrail;

// Cada pantalla de aquí es su propia raíz, así que cada una lleva su icono.
Breadcrumbs::for('dashboard', function (BreadcrumbTrail $trail): void {
    $trail->push(__('platform::menu.dashboard'), route('dashboard'), ['icon' => 'lucide-home']);
});

Breadcrumbs::for('settings', function (BreadcrumbTrail $trail): void {
    $trail->push(__('platform::settings.nav_settings'), route('settings'), ['icon' => 'lucide-settings']);
});

Breadcrumbs::for('platform.notifications.index', function (BreadcrumbTrail $trail): void {
    $trail->push(__('platform::notifications.title'), route('platform.notifications.index'), ['icon' => 'lucide-bell']);
});

Breadcrumbs::for('platform.docs.index', function (BreadcrumbTrail $trail): void {
    $trail->push(__('platform::docs.title'), route('platform.docs.index'), ['icon' => 'lucide-book-open']);
});

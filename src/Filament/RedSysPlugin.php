<?php

declare(strict_types=1);

namespace Core45\RedSys\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * Registers this gateway into a Filament panel.
 *
 * Currently a no-op beyond satisfying the Plugin contract: RedSys has no
 * gateway-specific admin resource of its own yet, it relies entirely on the
 * shared PaymentMethodsOverview page from core45/coreshop-payments-core.
 * Registered from RedSysServiceProvider::register() so a future settings
 * resource or widget only needs to be added here.
 */
final class RedSysPlugin implements Plugin
{
    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'coreshop-redsys';
    }

    public function register(Panel $panel): void
    {
        //
    }

    public function boot(Panel $panel): void
    {
        //
    }
}

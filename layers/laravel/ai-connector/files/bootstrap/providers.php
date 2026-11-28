<?php

declare(strict_types=1);

use App\Domain\Providers\AiConnectorServiceProvider;
use App\Domain\Providers\AppServiceProvider;

// Service providers of the application live in App\Domain\Providers. That namespace is the one
// exception to "the domain uses no container, facades or framework": the layer architecture test
// exempts exactly App\Domain\Providers.
//
// This file is owned by the LAST template layer of the variant that touches it: a layer that adds
// a provider overwrites the whole list instead of patching it, so the list stays explicit.
// A panel layer (laravel/ai-connector-filament, ...) comes after this layer and overwrites it with
// its own list that adds the panel's providers and its AI connector provider.
return [
    AppServiceProvider::class,
    AiConnectorServiceProvider::class,
];

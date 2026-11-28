<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use RuntimeException;

/** The connector is switched on but the key material is missing. */
final class ConnectorNotConfigured extends RuntimeException
{
}

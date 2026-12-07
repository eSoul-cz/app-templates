<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Cms;

use App\Application\Dto\Cms\PublishOutcome;
use App\Domain\Cms\PublishBlocked;
use App\Infrastructure\Models\User;
use Esoul\Cqrs\Contracts\CommandInterface;

/**
 * The Publish button of a site: check the site's content and configuration, ask its build to build it, record the publish.
 * Throws {@see PublishBlocked} when a publish cannot start; a build server that fails leaves a failed publish, which is the
 * outcome.
 *
 * @implements CommandInterface<PublishOutcome>
 */
final readonly class StartPublishCommand implements CommandInterface
{
    public function __construct(
        public User $user,
        public int $siteId,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Application\Dto\Cms;

/** What a visitor wrote in a form, and on which site (null when the site is not known). */
final readonly class FormMessage
{
    public function __construct(
        public string $form,
        public string $name,
        public string $email,
        public string $message,
        public ?int $siteId = null,
    ) {}
}

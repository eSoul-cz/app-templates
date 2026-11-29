<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

/**
 * The checks a variant's own CI runs, from the `ci` key of `variants/<name>.json`. A variant without it is neither checked nor published.
 * The CI (`templateVariantChecks` of the Jenkins libraries) turns `kind` and the keys that go with it into commands:
 *
 * - `laravel`: `js` (`full` or `assets`, required) and `wayfinder` (whether routes are generated before the JS build, default false);
 * - `lsr`: no further key;
 * - `astro`: `env` (variables of the check container) and `extra` (further commands, run last);
 * - `root`: no further key (a variant that ships a script and a document instead of an application).
 */
final readonly class VariantChecks
{
    public const string LARAVEL = 'laravel';
    public const string LSR = 'lsr';
    public const string ASTRO = 'astro';
    public const string ROOT = 'root';

    public const array KINDS = [self::LARAVEL, self::LSR, self::ASTRO, self::ROOT];

    public const array JS_CHECKS = ['full', 'assets'];

    /**
     * @param string                $kind      one of {@see KINDS}
     * @param bool                  $wayfinder `laravel` only
     * @param string|null           $js        `laravel` only, one of {@see JS_CHECKS}
     * @param array<string, string> $env       `astro` only
     * @param list<string>          $extra     `astro` only
     */
    public function __construct(
        public string $kind,
        public bool $wayfinder = false,
        public ?string $js = null,
        public array $env = [],
        public array $extra = [],
    ) {
    }

    /**
     * What `templates variants --json` prints for the checks: `kind` and only the keys that apply to it, so that the CI can pass the object on.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array {
        return match ($this->kind) {
            self::LARAVEL => ['kind' => $this->kind, 'wayfinder' => $this->wayfinder, 'js' => $this->js],
            self::ASTRO => ['kind' => $this->kind] + ($this->env === [] ? [] : ['env' => $this->env]) + ($this->extra === [] ? [] : ['extra' => $this->extra]),
            default => ['kind' => $this->kind],
        };
    }
}

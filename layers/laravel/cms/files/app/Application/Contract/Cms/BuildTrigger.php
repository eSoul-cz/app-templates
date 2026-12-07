<?php

declare(strict_types=1);

namespace App\Application\Contract\Cms;

/** Starts and watches the build that turns the saved content of a site into its static site. */
interface BuildTrigger
{
    /**
     * What the trigger misses to build the site (the names of env variables); empty when it can build it.
     *
     * @return list<string>
     */
    public function missingConfiguration(string $siteKey): array;

    /**
     * @param  array<string, string>  $parameters
     * @return string URL of the queued build
     */
    public function triggerBuild(string $siteKey, array $parameters): string;

    /**
     * Poll fallback for when the callback of the build did not arrive: queue item first, then the build.
     *
     * @return array{state: 'queued'|'running'|'success'|'failed', build_url: string|null}
     */
    public function buildStatus(string $siteKey, string $queueUrl, ?string $buildUrl): array;
}

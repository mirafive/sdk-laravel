<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

it('keeps the README section equal to the agent guide', function () use ($root): void {
    $guide = (string) file_get_contents($root.'/AGENT_GUIDE.md');
    $readme = (string) file_get_contents($root.'/README.md');
    $body = substr($guide, (int) strpos($guide, "\n\n") + 2);

    expect(str_ends_with($readme, "## For AI coding assistants\n\n".$body))
        ->toBeTrue('README.md differs from AGENT_GUIDE.md: edit the guide, then run `composer guide`.');
});

it('ships the agent guide in the package', function () use ($root): void {
    $rules = preg_split('/\R/', (string) file_get_contents($root.'/.gitattributes'), -1, PREG_SPLIT_NO_EMPTY);

    expect(array_filter($rules ?: [], static fn (string $rule): bool => str_contains($rule, 'AGENT_GUIDE') && str_contains($rule, 'export-ignore')))->toBe([]);
});

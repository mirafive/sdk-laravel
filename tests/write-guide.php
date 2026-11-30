<?php

declare(strict_types=1);

// Writes README.md's last section, "For AI coding assistants", from AGENT_GUIDE.md: composer guide.

$root = dirname(__DIR__);
$guide = (string) file_get_contents($root.'/AGENT_GUIDE.md');
$readme = (string) file_get_contents($root.'/README.md');

$heading = "## For AI coding assistants\n\n";
$body = substr($guide, (int) strpos($guide, "\n\n") + 2);
$start = strpos($readme, $heading);

if ($start === false || $body === '') {
    fwrite(STDERR, "README.md has no '## For AI coding assistants' section, or AGENT_GUIDE.md has no body.\n");
    exit(1);
}

file_put_contents($root.'/README.md', substr($readme, 0, $start).$heading.$body);

<?php

declare(strict_types = 1);

/**
 * Validates YAML and JSON files using Kirby's Symfony YAML parser and PHP's native JSON validator.
 *
 * Can be revisited once Oxlint adds native JSON/YAML support:
 * https://github.com
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);

$dirs = [
	'.github',
	'sandbox/site/blueprints'
];

// Use staged file paths passed via CLI (pre-commit) or scan directories
$files = array_slice($argv, 1);

if ($files === []) {
	foreach (['composer.json', 'package.json', 'tsconfig.json'] as $rootFile) {
		if (is_file($root . '/' . $rootFile)) {
			$files[] = $rootFile;
		}
	}

	foreach ($dirs as $dir) {
		if (!is_dir($root . '/' . $dir)) {
			continue;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(
				$root . '/' . $dir,
				FilesystemIterator::SKIP_DOTS
			)
		);

		foreach ($iterator as $file) {
			if ($file->isFile() && preg_match('/\.(ya?ml|json)$/i', $file->getFilename())) {
				$files[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}
	}
}

$errors = [];

foreach ($files as $file) {
	$fullPath = $root . '/' . $file;

	if (str_ends_with(strtolower($file), '.json')) {
		$content = file_get_contents($fullPath);
		if ($content === false || !json_validate($content)) {
			$errors[] = sprintf('%s: %s', $file, json_last_error_msg());
		}
		continue;
	}

	try {
		Yaml::parseFile($fullPath, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
	} catch (ParseException $e) {
		$errors[] = sprintf('%s: %s', $file, $e->getMessage());
	}
}

if ($errors !== []) {
	fwrite(STDERR, implode(PHP_EOL, $errors) . PHP_EOL);
	exit(1);
}

echo sprintf('✓ Config check passed (%d files checked).' . PHP_EOL, count($files));

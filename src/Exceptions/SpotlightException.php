<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Exceptions;

use RefactorCircus\Keystone\Exceptions\PackageException;

/**
 * Everything Spotlight throws, so a host can catch it in one place.
 *
 * On Keystone's package exception: the JSON API and the MCP tools pass the
 * message through as written, with a 409 unless a subclass says otherwise.
 */
abstract class SpotlightException extends PackageException {}

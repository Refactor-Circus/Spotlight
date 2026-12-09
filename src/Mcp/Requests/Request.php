<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Mcp\Requests;

use RefactorCircus\Keystone\Mcp\Requests\Request as BaseRequest;

/**
 * Base MCP request for Spotlight, on refactor-circus/keystone's shared
 * request.
 *
 * Mirrors the HTTP request: the same Data rules, the same policies from
 * `spotlight.policies` and the same Action, so each tool answers with its
 * route's payload and errors. The shared base marks every call as coming
 * over MCP.
 */
abstract class Request extends BaseRequest {}

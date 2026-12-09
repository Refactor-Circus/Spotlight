<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Http\Requests;

use RefactorCircus\Keystone\Http\Requests\Request as BaseRequest;

/**
 * Base HTTP request for Spotlight, on refactor-circus/keystone's shared
 * request.
 *
 * Each request validates with its Action's Data rules, authorizes through
 * the policies in `spotlight.policies` (`$this->allows()`), and calls that
 * Action from `persist()`, as the MCP request does. Guests get a 401,
 * signed-in users without the permission a 403.
 */
abstract class Request extends BaseRequest {}

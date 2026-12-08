<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\WellKnown;

use Friendica\BaseModule;
use Friendica\Core\System;
use Friendica\DI;

/**
 * Well-known URL password managers use to send users to the
 * change password page
 * @see https://w3c.github.io/webappsec-change-password-url/
 */
class ChangePassword extends BaseModule
{
	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		System::externalRedirect(DI::baseUrl() . '/settings/account', 302);
	}
}

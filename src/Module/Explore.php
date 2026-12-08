<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module;

use Friendica\BaseModule;
use Friendica\Core\System;
use Friendica\DI;

/**
 * Redirect the Mastodon-style explore page to the community stream,
 * which is Friendica's post discovery page
 */
class Explore extends BaseModule
{
	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		System::externalRedirect(DI::baseUrl() . '/community', 302);
	}
}

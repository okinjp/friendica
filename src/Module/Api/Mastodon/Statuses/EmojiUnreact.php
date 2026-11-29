<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Statuses;

use Friendica\Module\Api\Pleroma\Statuses\Reaction;

/**
 * Removes one emoji reaction of the current user from a status,
 * kmyblue style — the counterpart of POST .../react/{emoji}.
 *
 * POST /api/v1/statuses/{id}/unreact/{emoji}
 *
 * Shares the DELETE implementation (and its return value, the
 * updated status) via the Pleroma-style base class.
 * ien patch, core v2.17.
 */
class EmojiUnreact extends Reaction
{
	protected function post(array $request = [])
	{
		$this->react('unemojireact');
	}
}

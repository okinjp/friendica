<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Statuses;

use Friendica\Module\Api\Pleroma\Statuses\Reaction;

/**
 * Adds or removes an emoji reaction to a status, Fedibird/kmyblue style.
 *
 * PUT    /api/v1/statuses/{id}/emoji_reactions/{emoji}
 * DELETE /api/v1/statuses/{id}/emoji_reactions/{emoji}
 * POST   /api/v1/statuses/{id}/emoji_reactions   (emoji in the request body)
 * POST   /api/v1/statuses/{id}/react/{emoji}
 *
 * The behaviour is identical to the Pleroma-style endpoint; only the
 * path differs. Clients (ZonePane, Milktea, …) detect support through
 * the "emoji_reaction" entry in the instance's fedibird_capabilities.
 * kmyblue routes all of the write forms above to the same create
 * operation, so the POST forms (ien patch, core v2.18) share the PUT
 * implementation as well, including its return value (the updated
 * status) and its errors (422 for an unresolvable emoji, 404 for an
 * unknown or invisible status).
 */
class EmojiReaction extends Reaction
{
	protected function post(array $request = [])
	{
		// The body form carries the emoji in the request parameters
		// instead of the path; the /react/{emoji} form already has
		// it in the path parameters, like PUT.
		if (empty($this->parameters['emoji']) && !empty($request['emoji'])) {
			$this->parameters['emoji'] = (string) $request['emoji'];
		}

		$this->react('emojireact');
	}
}

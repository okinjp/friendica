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
 *
 * The behaviour is identical to the Pleroma-style endpoint; only the
 * path differs. Clients (ZonePane, Milktea, …) detect support through
 * the "emoji_reaction" entry in the instance's fedibird_capabilities.
 */
class EmojiReaction extends Reaction
{
}

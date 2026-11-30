<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Statuses;

use Friendica\Content\Text\BBCode;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\BaseApi;
use Friendica\Util\DateTimeFormat;

/**
 * Returns the edit history of a status in the Mastodon StatusEdit
 * shape: one entry per version, oldest first, with the current
 * version as the last entry.
 *
 * ien patch (core v2.17). Stock Friendica routes this endpoint to
 * Unimplemented (501), although the version data exists: every
 * incoming ActivityPub Update stores the previous version in the
 * post-history table (Post\History::add). This module serves those
 * stored versions. Two honest limitations follow from what
 * Friendica stores:
 * - History rows only exist for posts whose edits arrived via
 *   ActivityPub Update; posts edited locally by their author have
 *   no stored versions, so — exactly like Mastodon does for
 *   never-edited statuses — they get a single entry, the current
 *   version.
 * - Media attachments and polls are not versioned in Friendica,
 *   so only the current (last) entry carries them; stored versions
 *   return empty media and no poll.
 *
 * GET /api/v1/statuses/{id}/history
 *
 * Visibility follows the post itself, like the emoji_reactioned_by
 * list: whoever may see the post may see its history, and nobody
 * else gets more than a 404.
 */
class History extends BaseApi
{
	protected function rawContent(array $request = [])
	{
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$visible = $uid > 0 && Post::exists(['uri-id' => $this->parameters['id'], 'uid' => $uid]);

		$master = Post::selectFirst(['uri-id', 'private'], ['uri-id' => $this->parameters['id'], 'uid' => 0]);
		if (!$master) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		if (!$visible && (int) $master['private'] === Item::PRIVATE) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		$status = DI::mstdnStatus()->createFromUriId($master['uri-id'], $uid)->toArray();

		$edits = [];

		$rows = DBA::select(
			'post-history',
			['edited', 'content-warning', 'body', 'sensitive'],
			['uri-id' => $master['uri-id']],
			// Friendica DBA order flags: false = ASC, true = DESC.
			// Mastodon returns versions oldest first.
			['order' => ['edited' => false]]
		);
		foreach (DBA::toArray($rows) as $row) {
			// The stored 'rendered-html' cannot be trusted here:
			// ActivityPub updates refresh post-content 'body' but
			// leave 'rendered-html' at the first version, and
			// Post\History::add copies that stale value into every
			// later history row (verified live 2026-12-01 with a
			// post edited twice: both stored rows carried the v1
			// HTML, while 'body' was correct per version). Convert
			// the stored body exactly like the Status factory does
			// for the current version.
			$edits[] = [
				'content'           => BBCode::convertForUriId($master['uri-id'], (string) ($row['body'] ?? ''), BBCode::EXTERNAL),
				'spoiler_text'      => (string) ($row['content-warning'] ?? ''),
				'sensitive'         => (bool) ($row['sensitive'] ?? false),
				'created_at'        => DateTimeFormat::utc((string) $row['edited'], DateTimeFormat::JSON),
				'account'           => $status['account'],
				'media_attachments' => [],
				'emojis'            => [],
				'poll'              => null,
			];
		}

		// The current version closes the list. Its creation time is
		// the status' last edit time (falling back to the original
		// creation time for never-edited statuses).
		$edits[] = [
			'content'           => $status['content'],
			'spoiler_text'      => $status['spoiler_text'],
			'sensitive'         => $status['sensitive'],
			'created_at'        => $status['edited_at'] ?? $status['created_at'],
			'account'           => $status['account'],
			'media_attachments' => $status['media_attachments'],
			'emojis'            => $status['emojis'],
			'poll'              => $status['poll'],
		];

		$this->earlyJsonExit($edits);
	}
}

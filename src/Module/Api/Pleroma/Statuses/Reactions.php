<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Pleroma\Statuses;

use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\BaseApi;
use Friendica\Protocol\Activity;

/**
 * Lists the accounts that reacted to a status, Pleroma/Akkoma style.
 * Every account is returned as a Mastodon account with an additional
 * "emoji" field that holds the emoji of this account's reaction.
 * The list can be restricted to a single emoji with the "emoji" parameter.
 *
 * GET /api/v1/pleroma/statuses/{id}/reactions
 *
 * @see https://docs.pleroma.social/backend/development/API/pleroma_api/#emoji-reactions
 */
class Reactions extends BaseApi
{
	protected function rawContent(array $request = [])
	{
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		if (!$post = Post::selectOriginal(['uri-id'], ['uri-id' => $this->parameters['id'], 'uid' => [0, $uid]])) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		$condition = ['thr-parent-id' => $post['uri-id'], 'gravity' => Item::GRAVITY_ACTIVITY, 'verb' => Activity::EMOJIREACT, 'deleted' => false];
		if (!empty($request['emoji'])) {
			$condition['body'] = rawurldecode($request['emoji']);
		}

		// Scope the list to the caller's own view of the post (audit F-2):
		// querying the canonical post-view would also return reactions
		// that were delivered with a limited audience (stored as private
		// items) to anyone who knows the post id. post-user-view holds a
		// reaction only for the public copy (uid 0) and for users it was
		// actually delivered to, so the reactions a caller can list are
		// exactly the ones inside the post's audience as they see it.
		$condition['uid'] = [0, $uid];

		$activities = Post::select(['author-id', 'body'], $condition);

		$accounts = [];
		$seen     = [];

		while ($activity = Post::fetch($activities)) {
			// A reaction can exist both as the public copy and as the
			// caller's own copy; list each account + emoji pair once.
			$key = $activity['author-id'] . '|' . $activity['body'];
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;

			$account          = DI::mstdnAccount()->createFromContactId($activity['author-id'], $uid)->toArray();
			$account['emoji'] = $activity['body'];
			$accounts[]       = $account;
		}

		$this->earlyJsonExit($accounts);
	}
}

<?php

// Copyright (C) 2010-2026, the Friendica project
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
 * Visibility follows the post itself (audit F-2): whoever may see the
 * post may list its reactions, and nobody else gets more than a 404.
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

		// Gate on the parent post's own visibility for this caller.
		// The uid 0 rows in post-user-view are the master copies that
		// exist for every stored item — private ones included — so the
		// mere existence of a row proves nothing; what counts is
		// whether the caller holds their own copy of the post, or the
		// post is not private in the first place.
		$visible = $uid > 0 && Post::exists(['uri-id' => $this->parameters['id'], 'uid' => $uid]);

		$master = Post::selectFirstPost(['uri-id', 'private'], ['uri-id' => $this->parameters['id'], 'uid' => 0]);
		if (!$master) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		if (!$visible && (int) $master['private'] === Item::PRIVATE) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		// The gate passed, so list the post's reactions from their
		// master copies (exactly one row per reaction).
		$condition = ['thr-parent-id' => $master['uri-id'], 'gravity' => Item::GRAVITY_ACTIVITY, 'verb' => Activity::EMOJIREACT, 'deleted' => false, 'uid' => 0];
		if (!empty($request['emoji'])) {
			$condition['body'] = rawurldecode($request['emoji']);
		}

		$activities = Post::select(['author-id', 'body'], $condition);

		$accounts = [];

		while ($activity = Post::fetch($activities)) {
			$account          = DI::mstdnAccount()->createFromContactId($activity['author-id'], $uid)->toArray();
			$account['emoji'] = $activity['body'];
			$accounts[]       = $account;
		}

		$this->earlyJsonExit($accounts);
	}
}

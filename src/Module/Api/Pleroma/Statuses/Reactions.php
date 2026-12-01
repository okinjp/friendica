<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Pleroma\Statuses;

use Friendica\Content\Smilies;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post\EmojiReaction;
use Friendica\Model\Post;
use Friendica\Module\BaseApi;
use Friendica\Protocol\Activity;

/**
 * Lists the accounts that reacted to a status, Pleroma/Akkoma style.
 * Every account is returned as a Mastodon account with an additional
 * "emoji" field that holds the emoji of this account's reaction.
 * The list can be restricted to a single emoji with the "emoji" parameter.
 * Results are paged with "limit" (default and maximum 500) and "offset".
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

		$master = Post::selectFirst(['uri-id', 'private'], ['uri-id' => $this->parameters['id'], 'uid' => 0]);
		if (!$master) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		if (!$visible && (int) $master['private'] === Item::PRIVATE) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		// The gate passed, so list the post's reactions from their
		// master copies (exactly one row per reaction). Reactions are
		// recognised by their body, not only by the EmojiReact verb:
		// reactions that arrived from Misskey-family servers are stored
		// under the Like verb with the emoji as their body, and the
		// Status factory and the web UI both aggregate them by body —
		// this endpoint follows the same rule so all three agree.
		//
		// The list is paged (audit F-2 remainder): building a Mastodon
		// account per reaction is the expensive part, and this endpoint
		// answers unauthenticated callers for public posts, so the work
		// per request is bounded by the page size. Reactions are
		// recognised in PHP (see above), so paging counts matches while
		// streaming the candidate rows and stops one match past the
		// page — the scan itself never builds accounts for rows outside
		// the requested slice.
		$limit  = max(1, min((int) ($request['limit'] ?? 500), 500));
		$offset = max(0, (int) ($request['offset'] ?? 0));

		$condition = ['thr-parent-id' => $master['uri-id'], 'gravity' => Item::GRAVITY_ACTIVITY, 'deleted' => false, 'uid' => 0];
		$filter    = !empty($request['emoji']) ? rawurldecode($request['emoji']) : '';

		$activities = Post::select(['author-id', 'body', 'verb'], $condition, ['order' => ['uri-id' => true]]);

		$accounts = [];
		$matched  = 0;
		$hasMore  = false;

		while ($activity = Post::fetch($activities)) {
			$body = (string) $activity['body'];
			if ($body === '' || ($filter !== '' && $body !== $filter)) {
				continue;
			}
			$isReaction = EmojiReaction::isBody($body)
				|| $activity['verb'] === Activity::EMOJIREACT
				|| (mb_strlen($body) === 1 && Smilies::isEmojiPost($body));
			if (!$isReaction) {
				continue;
			}
			$matched++;
			if ($matched <= $offset) {
				continue;
			}
			if ($matched > $offset + $limit) {
				$hasMore = true;
				break;
			}
			$account          = DI::mstdnAccount()->createFromContactId($activity['author-id'], $uid)->toArray();
			$account['emoji'] = $body;
			$accounts[]       = $account;
		}

		if ($hasMore || $offset > 0) {
			$this->setPaginationLinkHeaderByOffsetLimit($offset, $limit);
		}

		$this->earlyJsonExit($accounts);
	}
}

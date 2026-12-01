<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Statuses;

use Friendica\Content\Smilies;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post\EmojiReaction;
use Friendica\Model\Post;
use Friendica\Module\BaseApi;
use Friendica\Protocol\Activity;

/**
 * Lists who reacted to a status with which emoji, Fedibird style:
 * one entry per reaction, carrying the emoji (name, icon URL for
 * custom emoji, home domain) and the account that reacted.
 *
 * ien patch (core v2.14). Fedibird / kmyblue clients (ZonePane)
 * call this endpoint from the reaction list of a post; stock
 * Friendica has no route for it and answered with the web UI's
 * HTML error page, which the client then displayed raw.
 *
 * GET /api/v1/statuses/{id}/emoji_reactioned_by
 *
 * Visibility follows the post itself, exactly like the Pleroma
 * reactions list (audit F-2): whoever may see the post may list
 * its reactions, and nobody else gets more than a 404.
 * Results are paged with "limit" (default and maximum 500) and "offset".
 */
class EmojiReactionedBy extends BaseApi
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

		// Same reaction recognition as the Pleroma list and the
		// Status factory: reactions are recognised by their body,
		// not only by the EmojiReact verb (Misskey-family reactions
		// are stored under the Like verb with the emoji as body).
		//
		// Paged like the Pleroma list (audit F-2 remainder): account
		// construction per reaction is the expensive part, so matches
		// are counted while streaming and only the requested slice is
		// built; the scan stops one match past the page.
		$limit  = max(1, min((int) ($request['limit'] ?? 500), 500));
		$offset = max(0, (int) ($request['offset'] ?? 0));

		$condition  = ['thr-parent-id' => $master['uri-id'], 'gravity' => Item::GRAVITY_ACTIVITY, 'deleted' => false, 'uid' => 0];
		$activities = Post::select(['uri-id', 'author-id', 'body', 'verb'], $condition, ['order' => ['uri-id' => true]]);

		$own_host = (string) parse_url((string) DI::baseUrl(), PHP_URL_HOST);

		$reactions = [];
		$matched   = 0;
		$hasMore   = false;

		while ($activity = Post::fetch($activities)) {
			$body = (string) $activity['body'];
			if ($body === '') {
				continue;
			}

			$parsed = EmojiReaction::parseBody($body);
			if ($parsed === null && $activity['verb'] !== Activity::EMOJIREACT && !(mb_strlen($body) === 1 && Smilies::isEmojiPost($body))) {
				continue;
			}

			// Only matches inside the requested slice pay for the
			// home-host lookup and the account construction.
			$matched++;
			if ($matched <= $offset) {
				continue;
			}
			if ($matched > $offset + $limit) {
				$hasMore = true;
				break;
			}

			if ($parsed !== null) {
				$home = EmojiReaction::homeHost($body);
				$entry = [
					'id'         => (string) $activity['uri-id'],
					'name'       => trim($parsed['name'], ':'),
					'url'        => $parsed['href'],
					'static_url' => $parsed['href'],
					'domain'     => ($home !== '' && $home !== $own_host) ? $home : null,
				];
			} else {
				$entry = [
					'id'         => (string) $activity['uri-id'],
					'name'       => $body,
					'url'        => null,
					'static_url' => null,
					'domain'     => null,
				];
			}

			$entry['account'] = DI::mstdnAccount()->createFromContactId($activity['author-id'], $uid);
			$reactions[]      = $entry;
		}

		if ($hasMore || $offset > 0) {
			$this->setPaginationLinkHeaderByOffsetLimit($offset, $limit);
		}

		$this->earlyJsonExit($reactions);
	}
}

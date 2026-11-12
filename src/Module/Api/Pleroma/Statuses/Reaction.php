<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Pleroma\Statuses;

use Friendica\Content\Smilies;
use Friendica\Database\DBA;
use Friendica\Database\DBStructure;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\BaseApi;
use Friendica\Util\Images;

/**
 * Adds or removes an emoji reaction to a status, Pleroma/Akkoma style.
 *
 * PUT    /api/v1/pleroma/statuses/{id}/reactions/{emoji}
 * DELETE /api/v1/pleroma/statuses/{id}/reactions/{emoji}
 *
 * The Fedibird-style module (Api\Mastodon\Statuses\EmojiReaction) reuses
 * this implementation for /api/v1/statuses/{id}/emoji_reactions/{emoji}.
 *
 * @see https://docs.pleroma.social/backend/development/API/pleroma_api/#emoji-reactions
 */
class Reaction extends BaseApi
{
	protected function put(array $request = [])
	{
		$this->react('emojireact');
	}

	protected function delete(array $request = [])
	{
		$this->react('unemojireact');
	}

	protected function react(string $verb)
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id']) || empty($this->parameters['emoji'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$emoji = rawurldecode($this->parameters['emoji']);

		$item = Post::selectOriginalForUser($uid, ['id', 'uri-id'], ['uri-id' => $this->parameters['id'], 'uid' => [$uid, 0]]);
		if (!DBA::isResult($item)) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		$body = self::resolveReactionBody($emoji, (int) $this->parameters['id'], $uid);
		if ($body === null) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		Item::performActivity($item['id'], $verb, $uid, null, null, null, null, $body);

		// @TODO Remove once mstdnStatus()->createFromUriId is fixed, see Favourite
		$isReblog = $item['uri-id'] != $this->parameters['id'];

		$this->earlyJsonExit(DI::mstdnStatus()->createFromUriId($this->parameters['id'], $uid, $isReblog)->toArray());
	}

	/**
	 * Resolves a client-supplied reaction identifier to the exact body
	 * string performActivity() stores for it:
	 *
	 * - a single Unicode emoji is stored as itself;
	 * - a custom emoji ("name", ":name:", "name@host", ":name@host:" —
	 *   "@." and this server's own host mean a local emoji) is stored in
	 *   the self-contained "[emoji=<icon URL>]:name:[/emoji]" form. The
	 *   icon URL is never taken from the client: it is reused from a
	 *   reaction already present on the post (ride-along) or, for local
	 *   emojis, from this server's registry (the tenpu_emojis table,
	 *   when the addon provides it).
	 *
	 * Returns null when the emoji cannot be resolved.
	 */
	public static function resolveReactionBody(string $emoji, int $uriId, int $uid): ?string
	{
		if ((mb_strlen($emoji) == 1) && Smilies::isEmojiPost($emoji)) {
			return $emoji;
		}

		$name = trim($emoji);
		if ((strlen($name) > 2) && str_starts_with($name, ':') && str_ends_with($name, ':')) {
			$name = substr($name, 1, -1);
		}

		$domain = null;
		if (str_contains($name, '@')) {
			[$name, $domain] = explode('@', $name, 2);
			$domain = rtrim($domain, ':');
		}

		if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
			return null;
		}

		$ownHost = (string) parse_url((string) DI::baseUrl(), PHP_URL_HOST);
		$isLocal = ($domain === null) || ($domain === '.') || ($domain === $ownHost);

		// Ride-along: reuse a reaction already present on this post.
		foreach (Item::customEmojiReactions($uriId, $uid) as $existing) {
			if (trim($existing['name'], ':') !== $name) {
				continue;
			}
			if (!$isLocal && (Item::customEmojiHomeHost($existing['body']) !== $domain)) {
				continue;
			}
			return $existing['body'];
		}

		if (!$isLocal) {
			return null;
		}

		// This server's own registry (provided by the tenpu_emojis addon).
		if (DBStructure::existsTable('tenpu_emojis')) {
			$row = DBA::selectFirst('tenpu_emojis', ['photo_rid'], ['shortcode' => $name]);
			if (DBA::isResult($row) && !empty($row['photo_rid'])) {
				$photo = DBA::selectFirst('photo', ['type'], ['resource-id' => $row['photo_rid'], 'scale' => 0]);
				$ext   = DBA::isResult($photo) ? Images::getExtensionByMimeType($photo['type']) : '';
				$url   = (string) DI::baseUrl() . '/photo/' . $row['photo_rid'] . '-0' . $ext;
				return '[emoji=' . $url . ']:' . $name . ':[/emoji]';
			}
		}

		return null;
	}
}

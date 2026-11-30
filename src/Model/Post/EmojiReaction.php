<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Model\Post;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Verb;
use Friendica\Protocol\Activity;

/**
 * Custom emoji reactions on posts.
 *
 * This logic lives outside Item on purpose: Item is already one of
 * the largest classes in the codebase, and the reaction storage,
 * aggregation and home-host resolution are self-contained.
 */
class EmojiReaction
{
	/**
	 * Whether the body is a custom-emoji reaction in the storage form
	 * "[emoji=<icon url>]:name:[/emoji]" — the same form note bodies use
	 * for remote emojis (see Processor::replaceEmojis). Keeping the
	 * original name and icon URL inside the body is what allows
	 * "ride-along" reactions: the emoji's home server gets its own
	 * emoji back and recognizes it.
	 */
	/**
	 * Whether an activity item's content is worth storing: like,
	 * dislike and emoji-react activities normally carry no content,
	 * except when the body is a single Unicode emoji or a custom
	 * emoji reaction body.
	 */
	public static function isContentBearingActivity(array $item): bool
	{
		return in_array($item['verb'] ?? '', [Activity::LIKE, Activity::DISLIKE, Activity::EMOJIREACT])
			&& !empty($item['body'])
			&& ((mb_strlen((string) $item['body']) == 1) || self::isBody((string) $item['body']));
	}

	/**
	 * Finds an existing reaction activity matching the given select
	 * condition and the exact reaction body, or false.
	 *
	 * A user can react with several different emojis to the same
	 * post, so an existing reaction only counts as "the same" when
	 * the emoji matches, unlike like/dislike where the verb alone
	 * identifies the activity. The emoji must not be matched in
	 * SQL: under utf8mb4_general_ci MySQL considers most
	 * astral-plane emoji equal to each other (measured: a stored
	 * 🍵 matched a lookup for 🧡), so candidates are fetched
	 * without the body condition and compared byte-exact in PHP.
	 */
	public static function findByBody(array $condition, string $body)
	{
		$candidates = Post::select(['id', 'guid', 'verb', 'body'], $condition);
		foreach (is_iterable($candidates) ? $candidates : [] as $candidate) {
			if (($candidate['body'] ?? '') === $body) {
				return $candidate;
			}
		}
		return false;
	}

	public static function isBody(string $body): bool
	{
		return (bool) preg_match('/^\[emoji=https?:\/\/[^\]]+\]:[A-Za-z0-9_]+:\[\/emoji\]$/', $body);
	}

	/**
	 * Splits a custom-emoji reaction body into name (":name:"), icon URL
	 * and the icon's host, or returns null for other bodies.
	 */
	public static function parseBody(string $body): ?array
	{
		if (!preg_match('/^\[emoji=(https?:\/\/[^\]]+)\](:[A-Za-z0-9_]+:)\[\/emoji\]$/', $body, $matches)) {
			return null;
		}

		return [
			'name' => $matches[2],
			'href' => $matches[1],
			'host' => (string) parse_url($matches[1], PHP_URL_HOST),
		];
	}

	/**
	 * Aggregates the custom emoji reactions on a post from the reaction
	 * items in the given user's view of the post. Grouping is byte-exact
	 * in PHP on purpose: the database collation equates most astral-plane
	 * characters, so SQL grouping cannot be trusted for emoji.
	 *
	 * @return array<int, array{body: string, name: string, url: string, count: int}>
	 */
	public static function aggregate(int $uriId, int $uid): array
	{
		$rows = DBA::select('post-user-view', ['body'], [
			'thr-parent-id' => $uriId,
			'uid'           => $uid,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'deleted'       => false,
		]);

		$grouped = [];
		foreach (DBA::toArray($rows) as $row) {
			$body = (string) ($row['body'] ?? '');
			if ($body === '' || !self::isBody($body)) {
				continue;
			}
			$grouped[$body] = ($grouped[$body] ?? 0) + 1;
		}

		$reactions = [];
		foreach ($grouped as $body => $count) {
			$parsed = self::parseBody($body);
			if ($parsed === null) {
				continue;
			}
			$reactions[] = ['body' => $body, 'name' => $parsed['name'], 'url' => $parsed['href'], 'count' => $count];
		}

		return $reactions;
	}

	/**
	 * The home instance host of a custom-emoji reaction body.
	 *
	 * The icon URL inside the body is not always on the instance host
	 * (Misskey serves files from a separate blob host), while the
	 * "name@host" form used for ride-along reactions needs the instance
	 * host. The emoji's home is the instance of the user who first
	 * brought it here, so a stored reaction with this body whose author
	 * is not local gives the answer. Falls back to the icon's host.
	 */
	/** @var array<string, string> Memoized home hosts per reaction body (the first bringer of an emoji never changes, so this cannot go stale in any way that matters). */
	private static array $homeHosts = [];

	public static function homeHost(string $body): string
	{
		self::$homeHosts[$body] ??= self::resolveHomeHost($body);

		return self::$homeHosts[$body];
	}

	private static function resolveHomeHost(string $body): string
	{
		$parsed = self::parseBody($body);
		if ($parsed === null) {
			return '';
		}

		$own_host = (string) parse_url((string) DI::baseUrl(), PHP_URL_HOST);
		if ($parsed['host'] === $own_host) {
			return $own_host;
		}

		// The scan itself stays unbounded on purpose: cutting it off
		// could miss the first foreign bringer and change the result.
		// What is compressed instead is the contact lookup — the
		// candidates' contacts are fetched with a single query instead
		// of one query per candidate (audit F-8).
		$author_ids = [];
		$candidates = Post::select(['author-id', 'body'], ['body' => $body, 'gravity' => Item::GRAVITY_ACTIVITY, 'deleted' => false]);
		foreach (is_iterable($candidates) ? $candidates : [] as $candidate) {
			if (($candidate['body'] ?? '') !== $body) {
				continue;
			}
			$author_ids[] = (int) $candidate['author-id'];
		}

		if (empty($author_ids)) {
			return $parsed['host'];
		}

		$hosts = [];
		foreach (DBA::toArray(DBA::select('contact', ['id', 'url'], ['id' => array_values(array_unique($author_ids))])) as $contact) {
			$host = !empty($contact['url']) ? (string) parse_url((string) $contact['url'], PHP_URL_HOST) : '';
			if ($host !== '') {
				$hosts[(int) $contact['id']] = $host;
			}
		}

		foreach ($author_ids as $author_id) {
			$host = $hosts[$author_id] ?? '';
			if ($host !== '' && $host !== $own_host) {
				return $host;
			}
		}

		return $parsed['host'];
	}

	/**
	 * The bodies of the given user's own emoji reactions on a post, as
	 * a set (body => true), fetched with a single query. Membership is
	 * meant to be tested byte-exact in PHP: SQL equality cannot be
	 * trusted for emoji under utf8mb4_general_ci, which equates most
	 * astral-plane characters with each other (audit F-9).
	 *
	 * @return array<string, true>
	 */
	/**
	 * Who reacted with what on a post, for the kmyblue/Fedibird
	 * "account_ids" field: a map from the stored reaction body (the
	 * emoji itself for Unicode reactions, the [emoji=…] form for
	 * custom ones) to the reacting accounts' ids, as strings.
	 *
	 * @return array<string, string[]>
	 */
	public static function accountIds(int $uriId, int $uid): array
	{
		$rows = DBA::select('post-user-view', ['body', 'author-id'], [
			'thr-parent-id' => $uriId,
			'uid'           => $uid,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'deleted'       => false,
		]);

		$map = [];
		foreach (DBA::toArray($rows) as $row) {
			$body = (string) ($row['body'] ?? '');
			if ($body === '') {
				continue;
			}
			// Only emoji reactions carry a body in activity items:
			// a single Unicode emoji or the custom-emoji storage form.
			if (!self::isBody($body) && mb_strlen($body) > 2) {
				continue;
			}
			$map[$body][(string) (int) ($row['author-id'] ?? 0)] = true;
		}

		// Account ids travel as strings in the Mastodon API; PHP turns
		// numeric string array keys into ints, so cast them back.
		return array_map(fn(array $ids): array => array_map(strval(...), array_keys($ids)), $map);
	}

	public static function ownBodies(int $uriId, int $uid): array
	{
		$bodies = [];
		if ($uid <= 0) {
			return $bodies;
		}

		$rows = Post::select(['body'], [
			'thr-parent-id' => $uriId,
			'uid'           => $uid,
			'origin'        => true,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'vid'           => Verb::getID(Activity::EMOJIREACT),
			'deleted'       => false,
		]);
		foreach (is_iterable($rows) ? $rows : [] as $row) {
			$body = (string) ($row['body'] ?? '');
			if ($body !== '') {
				$bodies[$body] = true;
			}
		}

		return $bodies;
	}
}

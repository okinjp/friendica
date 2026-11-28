<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Model\Post;

use Friendica\Content\Smilies;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Verb;
use Friendica\Protocol\Activity;

class Counts
{
	/**
	 * Insert or update a post-counts entry
	 *
	 * @param int $uri_id
	 */
	public static function update(int $uri_id, int $parent_uri_id, int $vid, string $verb, ?string $body = null)
	{
		if (!in_array($verb, [Activity::POST, Activity::LIKE, Activity::DISLIKE,
			Activity::ATTEND, Activity::ATTENDMAYBE, Activity::ATTENDNO,
			Activity::EMOJIREACT, Activity::ANNOUNCE, Activity::VIEW, Activity::READ])) {
			return true;
		}

		if ($body && Item::isCustomEmojiReactionBody($body)) {
			// Custom-emoji reactions are not counted in post-counts: its
			// "reaction" column only fits a single character. They are
			// aggregated from the stored reaction items where they are
			// displayed instead (custom_emojis addon).
			return true;
		}

		$condition = ['thr-parent-id' => $uri_id, 'vid' => $vid, 'deleted' => false, 'private' => [Item::PUBLIC, Item::UNLISTED]];

		if ($body == $verb) {
			$condition['body'] = null;
			$body              = '';
		} elseif ($verb == Activity::POST) {
			$condition['gravity'] = Item::GRAVITY_COMMENT;
			$body                 = '';
		} elseif ($body && mb_strlen($body) == 1 && Smilies::isEmojiPost($body)) {
			$condition['body'] = $body;
		} else {
			$body = '';
		}

		if (!empty($condition['body'])) {
			// The body is a single emoji here. It must be counted
			// byte-exact: utf8mb4_general_ci considers most astral-plane
			// emoji equal to each other, which merged different emoji
			// reactions into one count (measured on a general_ci node).
			$count_exact = function (bool $public_only) use ($uri_id, $vid, $condition): int {
				$sql = "SELECT COUNT(*) AS `count` FROM `post-view` WHERE `thr-parent-id` = ? AND `vid` = ? AND `deleted` = ? AND `body` = ? COLLATE utf8mb4_bin";
				$args = [$uri_id, $vid, false, $condition['body']];
				if ($public_only) {
					$sql .= " AND `private` IN (?, ?)";
					$args[] = Item::PUBLIC;
					$args[] = Item::UNLISTED;
				}
				$row = DBA::fetchFirst($sql, ...$args);
				return (int) ($row['count'] ?? 0);
			};
			$count       = $count_exact(true);
			$count_total = $count_exact(false);
		} else {
			$count       = Post::countPosts($condition);
			unset($condition['private']);
			$count_total = Post::countPosts($condition);
		}

		$fields = [
			'uri-id'        => $uri_id,
			'vid'           => $vid,
			'reaction'      => $body,
			'parent-uri-id' => $parent_uri_id,
			'count'         => $count,
		];

		if ($fields['count'] === 0 && $count_total === 0) {
			if (!empty($condition['body'])) {
				// Delete byte-exact as well, or the _ci match could take
				// a different emoji's row with it.
				DBA::p("DELETE FROM `post-counts` WHERE `uri-id` = ? AND `vid` = ? AND `reaction` = ? COLLATE utf8mb4_bin", $uri_id, $vid, $body);
			} else {
				DBA::delete('post-counts', ['uri-id' => $uri_id, 'vid' => $vid, 'reaction' => $body]);
			}
			return true;
		}

		return DBA::insert('post-counts', $fields, Database::INSERT_UPDATE);
	}

	public static function updateForPost(int $uri_id, int $parent_uri_id)
	{
		self::update($uri_id, $parent_uri_id, Verb::getID(Activity::POST), Activity::POST);

		// Group the body byte-exact (COLLATE utf8mb4_bin): under
		// utf8mb4_general_ci different astral-plane emoji would collapse
		// into a single group and be counted as one reaction.
		$activities = DBA::p("SELECT `parent-uri-id`, `vid`, `verb`, `body` FROM `post-view` WHERE `thr-parent-id` = ? AND `gravity` = ? AND `vid` IS NOT NULL GROUP BY `parent-uri-id`, `vid`, `verb`, `body` COLLATE utf8mb4_bin", $uri_id, Item::GRAVITY_ACTIVITY);
		while ($activity = DBA::fetch($activities)) {
			self::update($uri_id, $activity['parent-uri-id'], $activity['vid'], $activity['verb'], $activity['body']);
		}
		DBA::close($activities);
	}

	/**
	 * Retrieves counts of the given condition
	 *
	 * @param array $condition
	 *
	 * @return array
	 */
	public static function get(array $condition): array
	{
		$counts = [];

		$activity_verbs = [
			Verb::getID(Activity::LIKE),
			Verb::getID(Activity::DISLIKE),
			Verb::getID(Activity::ATTEND),
			Verb::getID(Activity::ATTENDMAYBE),
			Verb::getID(Activity::ATTENDNO),
			Verb::getID(Activity::ANNOUNCE),
			Verb::getID(Activity::VIEW),
			Verb::getID(Activity::READ),
		];

		$verbs = array_merge($activity_verbs, [Verb::getID(Activity::EMOJIREACT), Verb::getID(Activity::POST)]);

		$condition  = DBA::mergeConditions($condition, ['vid' => $verbs]);
		$countquery = DBA::select('post-counts-view', [], $condition);
		while ($count = DBA::fetch($countquery)) {
			if (!empty($count['reaction'])) {
				$count['verb'] = Activity::EMOJIREACT;
				$count['vid']  = Verb::getID($count['verb']);
			} elseif (in_array($count['vid'], $activity_verbs)) {
				$count['reaction'] = $count['verb'];
			}
			$counts[] = $count;
		}
		DBA::close($countquery);
		return $counts;
	}
}

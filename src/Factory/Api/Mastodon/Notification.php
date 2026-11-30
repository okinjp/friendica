<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Factory\Api\Mastodon;

use Friendica\BaseFactory;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post\EmojiReaction;
use Friendica\Navigation\Notifications\Entity\Notification as NotificationEntity;
use Friendica\Navigation\Notifications\Exception\UnexpectedNotificationTypeException;
use Friendica\Object\Api\Mastodon\Notification as MstdnNotification;
use Friendica\Protocol\Activity;
use Psr\Log\LoggerInterface;
use Friendica\Navigation\Notifications\Entity;
use Friendica\Model\Post;

class Notification extends BaseFactory
{
	public function __construct(LoggerInterface $logger, private readonly Account $mstdnAccountFactory, private readonly Status $mstdnStatusFactory)
	{
		parent::__construct($logger);
	}

	/**
	 * @param NotificationEntity $Notification
	 *
	 * @return MstdnNotification
	 * @throws UnexpectedNotificationTypeException
	 */
	public function createFromNotification(NotificationEntity $Notification): MstdnNotification
	{
		$type = self::getType($Notification);

		if ($type === '') {
			throw new UnexpectedNotificationTypeException();
		}

		$account = $this->mstdnAccountFactory->createFromContactId($Notification->actorId, $Notification->uid);

		if ($Notification->targetUriId) {
			try {
				$status = $this->mstdnStatusFactory->createFromUriId($Notification->targetUriId, $Notification->uid, false);
			} catch (\Exception) {
				$status = null;
			}
		} else {
			$status = null;
		}

		$emoji_reaction = null;
		if ($type === MstdnNotification::TYPE_EMOJI_REACTION) {
			$emoji_reaction = $this->createEmojiReaction($Notification);
			if ($emoji_reaction === null) {
				// The reaction itself is gone (undone reactions keep
				// their notification row, as favourites do), and with
				// no emoji left to show, the notification is dropped
				// instead of resurfacing as a plain favourite.
				throw new UnexpectedNotificationTypeException();
			}
		}

		return new MstdnNotification($Notification->id, $type, $Notification->created, $account, $status, $Notification->dismissed, $emoji_reaction);
	}

	/**
	 * Builds the kmyblue-style emoji_reaction object for a
	 * notification from the actor's newest reaction item on the
	 * target status: when one actor reacted with several different
	 * emoji, the newest one represents the notification.
	 *
	 * Unicode reactions carry only name/count/me; custom emoji add
	 * url/static_url/domain (null for this server) and, when the
	 * icon's dimensions are known, width/height — the same shape
	 * the Status factory emits for emoji_reactions entries.
	 *
	 * @return array|null null when no reaction item is left
	 */
	private function createEmojiReaction(NotificationEntity $Notification): ?array
	{
		if (!$Notification->targetUriId) {
			return null;
		}

		$rows = DBA::select('post-user-view', ['body'], [
			'thr-parent-id' => $Notification->targetUriId,
			'uid'           => $Notification->uid,
			'author-id'     => $Notification->actorId,
			'verb'          => Activity::EMOJIREACT,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'deleted'       => false,
		], ['order' => ['id' => true], 'limit' => 5]);

		foreach (DBA::toArray($rows) as $row) {
			$body = (string) ($row['body'] ?? '');
			if ($body === '') {
				continue;
			}

			$parsed = EmojiReaction::parseBody($body);
			if ($parsed !== null) {
				$reaction = [
					'name'       => trim($parsed['name'], ':'),
					'count'      => 1,
					'me'         => false,
					'url'        => $parsed['href'],
					'static_url' => $parsed['href'],
				];

				$host              = EmojiReaction::homeHost($body);
				$reaction['domain'] = (($host === '') || ($host === (string) parse_url((string) DI::baseUrl(), PHP_URL_HOST))) ? null : $host;

				$dimensions = $this->mstdnStatusFactory->customEmojiDimensions($parsed['href']);
				if ($dimensions !== null) {
					$reaction['width']  = $dimensions[0];
					$reaction['height'] = $dimensions[1];
				}

				return $reaction;
			}

			// A Unicode reaction stores the emoji itself as the body
			// (a Misskey-style reaction arrives the same way). Any
			// longer or structured body is not a reaction to show.
			if (!str_contains($body, '[') && (mb_strlen($body) <= 10)) {
				return [
					'name'  => $body,
					'count' => 1,
					'me'    => false,
				];
			}
		}

		return null;
	}

	/**
	 * Computes the Mastodon notification type from the given local notification
	 *
	 * @param Entity\Notification $Notification
	 * @return string
	 * @throws \Exception
	 */
	public static function getType(Entity\Notification $Notification): string
	{
		if (($Notification->verb == Activity::FOLLOW) && ($Notification->type === Post\UserNotification::TYPE_NONE)) {
			$contact = Contact::getById($Notification->actorId, ['pending', 'uri-id', 'uid']);
			if (($contact['uid'] == 0) && !empty($contact['uri-id'])) {
				$contact = Contact::selectFirst(['pending'], ['uri-id' => $contact['uri-id'], 'uid' => $Notification->uid]);
			}

			if (!isset($contact['pending'])) {
				return '';
			}

			$type = $contact['pending'] ? MstdnNotification::TYPE_INTRODUCTION : MstdnNotification::TYPE_FOLLOW;
		} elseif (($Notification->verb == Activity::ANNOUNCE)
			&& in_array($Notification->type, [Post\UserNotification::TYPE_DIRECT_COMMENT, Post\UserNotification::TYPE_DIRECT_THREAD_COMMENT])) {
			$type = MstdnNotification::TYPE_RESHARE;
		} elseif (($Notification->verb == Activity::EMOJIREACT)
			&& in_array($Notification->type, [Post\UserNotification::TYPE_DIRECT_COMMENT, Post\UserNotification::TYPE_DIRECT_THREAD_COMMENT])) {
			$type = MstdnNotification::TYPE_EMOJI_REACTION;
		} elseif (in_array($Notification->verb, [Activity::LIKE, Activity::DISLIKE])
			&& in_array($Notification->type, [Post\UserNotification::TYPE_DIRECT_COMMENT, Post\UserNotification::TYPE_DIRECT_THREAD_COMMENT])) {
			$type = MstdnNotification::TYPE_LIKE;
		} elseif ($Notification->type === Post\UserNotification::TYPE_SHARED) {
			$type = MstdnNotification::TYPE_POST;
		} elseif (in_array($Notification->type, [
			Post\UserNotification::TYPE_EXPLICIT_TAGGED,
			Post\UserNotification::TYPE_IMPLICIT_TAGGED,
			Post\UserNotification::TYPE_DIRECT_COMMENT,
			Post\UserNotification::TYPE_DIRECT_THREAD_COMMENT,
			Post\UserNotification::TYPE_THREAD_COMMENT,
		])) {
			$type = MstdnNotification::TYPE_MENTION;
		} else {
			return '';
		}

		return $type;
	}
}

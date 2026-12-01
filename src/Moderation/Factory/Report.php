<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Moderation\Factory;

use Friendica\Capabilities\ICanCreateFromTableRow;
use Friendica\Core\System;
use Friendica\Model\Contact;
use Friendica\Model\GServer;
use Friendica\Moderation\Collection;
use Friendica\Moderation\Entity;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

class Report extends \Friendica\BaseFactory implements ICanCreateFromTableRow
{
	public function __construct(
		LoggerInterface $logger,
		private readonly ClockInterface $clock,
	) {
		parent::__construct($logger);
	}

	/**
	 * @param array                        $row   `report` table row
	 * @param Collection\Report\Posts|null $posts List of posts attached to the report
	 * @param Collection\Report\Rules|null $rules List of rules from the terms of service, see System::getRules()
	 * @return Entity\Report
	 * @throws \Exception
	 */
	public function createFromTableRow(array $row, ?Collection\Report\Posts $posts = null, ?Collection\Report\Rules $rules = null): Entity\Report
	{
		return new Entity\Report(
			$row['reporter-id'],
			$row['cid'],
			$row['gsid'],
			new \DateTimeImmutable($row['created'], new \DateTimeZone('UTC')),
			$row['category-id'],
			$row['uid'],
			$row['comment'],
			$row['forward'],
			$posts ?? new Collection\Report\Posts(),
			$rules ?? new Collection\Report\Rules(),
			$row['public-remarks'],
			$row['private-remarks'],
			$row['edited'] ? new \DateTimeImmutable($row['edited'], new \DateTimeZone('UTC')) : null,
			$row['status'],
			$row['resolution'],
			$row['assigned-uid'],
			$row['last-editor-uid'],
			$row['id'],
		);
	}

	/**
	 * Creates a Report entity from a Mastodon API /reports request
	 *
	 * @param array  $rules      Line-number indexed node rules array, see System::getRules(true)
	 * @param int    $reporterId
	 * @param int    $cid
	 * @param ?int   $gsid
	 * @param string $comment
	 * @param string $category
	 * @param bool   $forward
	 * @param array  $postUriIds
	 * @param array  $ruleIds
	 * @param ?int   $uid
	 * @return Entity\Report
	 * @see \Friendica\Module\Api\Mastodon\Reports::post()
	 */
	public function createFromReportsRequest(array $rules, int $reporterId, int $cid, ?int $gsid, string $comment = '', string $category = '', bool $forward = false, array $postUriIds = [], array $ruleIds = [], ?int $uid = null): Entity\Report
	{
		if (count($ruleIds)) {
			$categoryId = Entity\Report::CATEGORY_VIOLATION;
		} elseif ($category == 'spam') {
			$categoryId = Entity\Report::CATEGORY_SPAM;
		} else {
			$categoryId = Entity\Report::CATEGORY_OTHER;
		}

		return new Entity\Report(
			$reporterId,
			$cid,
			$this->resolveGsid($cid, $gsid),
			$this->clock->now(),
			$categoryId,
			$uid,
			$comment,
			$forward,
			new Collection\Report\Posts(array_map(fn ($uriId): \Friendica\Moderation\Entity\Report\Post => new Entity\Report\Post($uriId), $postUriIds)),
			new Collection\Report\Rules(array_map(fn ($lineId): \Friendica\Moderation\Entity\Report\Rule => new Entity\Report\Rule($lineId, $rules[$lineId] ?? ''), $ruleIds)),
		);
	}

	public function createFromForm(array $rules, int $cid, int $reporterId, int $categoryId, array $ruleIds, string $comment, array $uriIds, bool $forward): Entity\Report
	{
		$contact = Contact::getById($cid, ['gsid', 'baseurl']);
		if (!$contact) {
			throw new \InvalidArgumentException('Contact with id: ' . $cid . ' not found');
		}

		if (!in_array($categoryId, Entity\Report::CATEGORIES)) {
			throw new \OutOfBoundsException('Category with id: ' . $categoryId . ' not found in set: [' . implode(', ', Entity\Report::CATEGORIES) . ']');
		}

		return new Entity\Report(
			Contact::getPublicIdByUserId($reporterId),
			$cid,
			$this->resolveGsid($cid, $contact['gsid'] ?? null, $contact['baseurl'] ?? null),
			$this->clock->now(),
			$categoryId,
			$reporterId,
			$comment,
			$forward,
			new Collection\Report\Posts(array_map(fn ($uriId): \Friendica\Moderation\Entity\Report\Post => new Entity\Report\Post($uriId), $uriIds)),
			new Collection\Report\Rules(array_map(fn ($lineId): \Friendica\Moderation\Entity\Report\Rule => new Entity\Report\Rule($lineId, $rules[$lineId] ?? ''), $ruleIds)),
		);
	}

	/**
	 * Determines the gserver id for a report about the given contact.
	 *
	 * The gsid stored with a contact can be NULL, depending on how the
	 * contact was created, while a report requires a valid gserver id:
	 * the report table's gsid column is a foreign key into the gserver
	 * table, so there is no usable "unknown server" fallback value.
	 * Like Contact's own maintenance, the id is therefore derived from
	 * the contact's baseurl when it isn't stored with the contact.
	 *
	 * @param int      $cid     ID of the contact being reported
	 * @param int|null $gsid    Gserver id stored with the contact, if any
	 * @param string|null $baseurl Base URL of the contact's server, if already loaded
	 * @return int
	 * @throws \InvalidArgumentException When the contact doesn't exist or its server cannot be determined
	 */
	private function resolveGsid(int $cid, ?int $gsid, ?string $baseurl = null): int
	{
		if (!empty($gsid)) {
			return $gsid;
		}

		if ($baseurl === null) {
			$contact = Contact::getById($cid, ['gsid', 'baseurl']);
			if (!$contact) {
				throw new \InvalidArgumentException('Contact with id: ' . $cid . ' not found');
			}

			$gsid    = $contact['gsid'] ?? null;
			$baseurl = $contact['baseurl'] ?? null;
		}

		if (empty($gsid) && !empty($baseurl)) {
			$gsid = GServer::getRealID($baseurl, true);
		}

		if (empty($gsid)) {
			throw new \InvalidArgumentException('Cannot determine the gserver id for contact with id: ' . $cid);
		}

		return $gsid;
	}
}

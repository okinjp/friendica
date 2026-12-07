<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Object\Api\Mastodon;

use Friendica\BaseDataTransferObject;

/**
 * @see https://docs.joinmastodon.org/entities/TermsOfService/
 */
class TermsOfService extends BaseDataTransferObject
{
	/** @var string|null (Date) */
	protected $effective_date;
	/** @var bool */
	protected $effective;
	/** @var string */
	protected $content;
	/** @var TermsOfService|null */
	protected $succeeded_by;

	public function __construct(?string $effective_date, bool $effective, string $content, ?TermsOfService $succeeded_by = null)
	{
		$this->effective_date = $effective_date;
		$this->effective      = $effective;
		$this->content        = $content;
		$this->succeeded_by   = $succeeded_by;
	}
}

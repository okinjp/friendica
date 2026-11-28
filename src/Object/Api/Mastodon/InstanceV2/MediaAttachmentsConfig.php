<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Object\Api\Mastodon\InstanceV2;

use Friendica\BaseDataTransferObject;

/**
 * Class MediaAttachmentsConfig
 *
 * @see https://docs.joinmastodon.org/entities/Instance/
 */
class MediaAttachmentsConfig extends BaseDataTransferObject
{
	/** @var string[] */
	protected $supported_mime_types;
	/** @var int */
	protected $image_size_limit;
	/** @var int */
	protected $image_matrix_limit;
	/** @var int */
	protected $video_size_limit = 0;
	/** @var int */
	protected $video_frame_rate_limit = 60;
	/** @var int */
	protected $video_matrix_limit = 0;

	/**
	 * @param array $supported_mime_types
	 */
	public function __construct(array $supported_mime_types, int $image_size_limit, int $image_matrix_limit, int $media_size_limit)
	{
		// Some clients (e.g. the official Mastodon app) parse these
		// limits as signed 32-bit ints. The value derived from PHP's
		// upload_max_filesize can be exactly 2 GiB (2147483648), one
		// past INT32_MAX, which makes such clients reject the whole
		// instance response as "not a Mastodon server". Clamp the
		// advertised limits to the int32 range; this only changes the
		// advertised numbers, not the actual upload handling.
		$this->supported_mime_types = $supported_mime_types;
		$this->image_size_limit     = min($image_size_limit, 2147483647);
		$this->image_matrix_limit   = $image_matrix_limit;
		$this->video_size_limit     = min($media_size_limit, 2147483647);
		$this->video_matrix_limit   = $image_matrix_limit;
	}
}

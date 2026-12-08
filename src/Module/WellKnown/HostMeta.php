<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\WellKnown;

use Friendica\BaseModule;
use Friendica\DI;
use Friendica\Module\Response;
use Friendica\Util\HTTPCache;

/**
 * Host metadata document pointing discovery clients at the WebFinger endpoint
 * @see https://www.rfc-editor.org/rfc/rfc6415
 */
class HostMeta extends BaseModule
{
	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		$template = DI::baseUrl() . '/.well-known/webfinger?resource={uri}';

		header(sprintf('Cache-Control: max-age=%d, public, immutable', HTTPCache::DISCOVERY_MAX_AGE));

		if (($this->parameters['extension'] ?? '') === 'json') {
			$this->earlyJsonExit(['links' => [['rel' => 'lrdd', 'template' => $template]]]);
		}

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<XRD xmlns="http://docs.oasis-open.org/ns/xri/xrd-1.0">' . "\n"
			. '  <Link rel="lrdd" template="' . htmlspecialchars($template, ENT_XML1) . '"/>' . "\n"
			. '</XRD>' . "\n";

		$this->earlyHttpExit($xml, Response::TYPE_XML, 'application/xrd+xml; charset=utf-8');
	}
}

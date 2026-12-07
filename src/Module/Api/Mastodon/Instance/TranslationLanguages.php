<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Instance;

use Friendica\DI;
use Friendica\Event\ArrayFilterEvent;
use Friendica\Module\BaseApi;
use Friendica\Network\HTTPException;

/**
 * @see https://docs.joinmastodon.org/methods/instance/#translation_languages
 */
class TranslationLanguages extends BaseApi
{
	/**
	 * @throws HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		// Friendica itself does not provide translation, addons offering it
		// can fill the map of source language to target languages.
		$languages = DI::eventDispatcher()->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::TRANSLATION_LANGUAGES, [])
		)->getArray();

		$this->earlyJsonExit((object) $languages);
	}
}

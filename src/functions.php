<?php
/**
 * Public API for themes and plugins.
 *
 * @package ASpeedy_Multilingual
 */

use ASpeedy\Multilingual\Languages;
use ASpeedy\Multilingual\Switcher;
use ASpeedy\Multilingual\Translations;

defined( 'ABSPATH' ) || exit;

/** Current language code. */
function aspeedy_ml_current_language(): string {
	return Languages::current();
}

/** Default language code. */
function aspeedy_ml_default_language(): string {
	return Languages::default();
}

/** All languages with their settings. */
function aspeedy_ml_languages(): array {
	return Languages::all();
}

/** ID of the translation of a post in a language, or 0. */
function aspeedy_ml_get_translation( int $id, string $lang, string $type = 'post' ): int {
	return Translations::get( $id, $lang, $type );
}

/** Language => ID for every translation of a post, itself included. */
function aspeedy_ml_get_translations( int $id, string $type = 'post' ): array {
	return Translations::all( $id, $type );
}

/** Echo the language switcher. */
function aspeedy_ml_switcher( array $args = array() ): void {
	echo Switcher::render( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
}

<?php
/**
 * Wires the services. The router runs immediately so the language is known before WordPress parses the request.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function boot(): void {
		Install::maybe_upgrade();
		Router::detect();
		Locale::init();
		Translations::init();
		Query::init();
		Terms::init();
		Slugs::init();
		Media::init();
		Links::init();
		Seo::init();
		Switcher::init();
		SeoOutput::init();
		SeoPanel::init();
		Sitemaps::init();
		Strings::init();
		if ( is_admin() ) {
			Admin::init();
			Import::init();
		}
	}
}

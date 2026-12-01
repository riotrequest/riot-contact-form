<?php
/**
 * GitHub release discovery for WordPress plugin updates.
 */

defined( 'ABSPATH' ) || exit;

const RIOTCF_RELEASE_REPO = 'riotrequest/riot-contact-form';
const RIOTCF_RELEASE_CACHE = 'riotcf_github_release_version';
const RIOTCF_UPDATE_SLUG = 'riot-contact-form';
const RIOTCF_UPDATE_BASENAME = 'riot-contact-form/riot-contact-form.php';

function riotcf_register_updates(): void {
	add_filter( 'update_plugins_github.com', 'riotcf_release_update', 10, 3 );
	add_filter( 'plugins_api', 'riotcf_release_details', 10, 3 );
	add_action( 'delete_site_transient_update_plugins', 'riotcf_clear_release_cache', 10, 0 );
}

function riotcf_clear_release_cache(): void {
	delete_site_transient( RIOTCF_RELEASE_CACHE );
}

function riotcf_github_updates_disabled(): bool {
	return defined( 'RIOTCF_DISABLE_GITHUB_UPDATES' ) && RIOTCF_DISABLE_GITHUB_UPDATES;
}

function riotcf_release_update( $update, array $plugin_data, string $plugin_file ) {
	$repository = 'https://github.com/' . RIOTCF_RELEASE_REPO;

	// The uploaded ZIP replaces the existing plugin directory.
	if ( $update || RIOTCF_UPDATE_BASENAME !== $plugin_file
		|| $repository !== ( $plugin_data['UpdateURI'] ?? '' )
		|| riotcf_github_updates_disabled() ) {
		return $update;
	}

	$installed = $plugin_data['Version'] ?? '';
	if ( ! is_string( $installed ) || '' === $installed ) {
		return $update;
	}

	$can_fetch = wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI )
		|| ( is_admin() && ! wp_doing_ajax() && 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' )
			&& current_user_can( 'update_plugins' ) );
	$version   = riotcf_latest_release_version( $repository, $can_fetch );

	if ( '' === $version ) {
		return $update;
	}

	$details = array(
		'slug'    => RIOTCF_UPDATE_SLUG,
		'version' => $version,
		'url'     => "$repository/releases/tag/v$version",
	);

	if ( version_compare( $version, $installed, '>' ) ) {
		$details['package'] = "$repository/releases/download/v$version/riot-contact-form.zip";
	}

	return $details;
}

function riotcf_release_details( $result, string $action, $args ) {
	if ( false !== $result || 'plugin_information' !== $action || ! is_object( $args )
		|| RIOTCF_UPDATE_SLUG !== ( $args->slug ?? '' )
		|| RIOTCF_UPDATE_BASENAME !== plugin_basename( RIOTCF_FILE ) ) {
		return $result;
	}

	$repository = 'https://github.com/' . RIOTCF_RELEASE_REPO;
	$plugin     = get_plugin_data( RIOTCF_FILE, false, false );
	if ( $repository !== $plugin['UpdateURI'] || '' === $plugin['Version'] ) {
		return $result;
	}

	$version = $plugin['Version'];
	$notes   = "$repository/releases";
	$latest  = riotcf_github_updates_disabled() ? '' : riotcf_latest_release_version( $repository, false );
	if ( '' !== $latest && version_compare( $latest, $version, '>=' ) ) {
		$version = $latest;
		$notes  .= "/tag/v$latest";
	}

	return (object) array(
		'name'     => esc_html( $plugin['Name'] ),
		'slug'     => RIOTCF_UPDATE_SLUG,
		'version'  => esc_html( $version ),
		'homepage' => $repository,
		'external' => true,
		'sections' => array(
			'description' => '<p>' . esc_html( $plugin['Description'] ) . '</p>',
			'changelog'   => sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( $notes ),
				esc_html__( 'View release notes on GitHub', 'riot-contact-form' )
			),
		),
	);
}

function riotcf_latest_release_version( string $repository, bool $can_fetch ): string {
	$cached = get_site_transient( RIOTCF_RELEASE_CACHE );
	if ( is_string( $cached ) ) {
		return $cached;
	}
	if ( ! $can_fetch ) {
		return '';
	}

	$response = wp_safe_remote_get(
		'https://api.github.com/repos/' . RIOTCF_RELEASE_REPO . '/releases/latest',
		array(
			'timeout'             => 5,
			'redirection'         => 0,
			'limit_response_size' => 256 * 1024,
			'user-agent'          => 'riot-contact-form',
			'headers'             => array( 'Accept' => 'application/vnd.github+json' ),
		)
	);

	$version = '';
	if ( 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
		$release = json_decode( wp_remote_retrieve_body( $response ), true );
		$version = riotcf_validated_release_version( $release, $repository );
	}

	// GitHub's anonymous API has a request limit. Briefly cache even an empty result.
	set_site_transient( RIOTCF_RELEASE_CACHE, $version, $version ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );

	return $version;
}

function riotcf_validated_release_version( $release, string $repository ): string {
	if ( ! is_array( $release ) || false !== ( $release['draft'] ?? null )
		|| false !== ( $release['prerelease'] ?? null ) ) {
		return '';
	}

	$tag = $release['tag_name'] ?? null;
	if ( ! is_string( $tag ) || ! preg_match( '/\Av((?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*))\z/', $tag, $match ) ) {
		return '';
	}

	$assets = $release['assets'] ?? null;
	if ( ! is_array( $assets ) ) {
		return '';
	}

	$filename = 'riot-contact-form.zip';
	$package  = "$repository/releases/download/$tag/$filename";
	foreach ( $assets as $asset ) {
		if ( is_array( $asset ) && $filename === ( $asset['name'] ?? null )
			&& 'uploaded' === ( $asset['state'] ?? null )
			&& $package === ( $asset['browser_download_url'] ?? null )
			&& is_int( $asset['size'] ?? null ) && $asset['size'] > 0 ) {
			return $match[1];
		}
	}

	return '';
}

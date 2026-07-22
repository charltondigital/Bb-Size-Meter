<?php
/**
 * Plugin Name: Plugin Size Meter
 * Description: Measures the on-disk size of installed plugins and generates the constant line to paste into a release. Development tool — not for client sites.
 * Author: Charlton Digital
 * Version: 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Directories and files excluded from the "ships" total. A GitHub zipball omits
 * .git but keeps everything else, so this is what actually lands in a release.
 */
function bbsm_excluded() {
	return array( '.git', 'node_modules', '.DS_Store', '.idea', '.vscode' );
}

/**
 * Walk a directory and total up file sizes.
 *
 * @return array { ships_bytes, all_bytes, ships_files, all_files }
 */
function bbsm_measure( $dir ) {
	$result = array(
		'ships_bytes' => 0,
		'all_bytes'   => 0,
		'ships_files' => 0,
		'all_files'   => 0,
	);

	if ( ! is_dir( $dir ) ) {
		return $result;
	}

	$excluded = bbsm_excluded();

	try {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
	} catch ( Exception $e ) {
		return $result;
	}

	foreach ( $iterator as $item ) {
		if ( ! $item->isFile() ) {
			continue;
		}

		$size = $item->getSize();
		$result['all_bytes'] += $size;
		$result['all_files']++;

		$relative = str_replace( $dir, '', $item->getPathname() );
		$skip     = false;
		foreach ( $excluded as $needle ) {
			if ( false !== strpos( $relative, DIRECTORY_SEPARATOR . $needle ) || basename( $relative ) === $needle ) {
				$skip = true;
				break;
			}
		}

		if ( ! $skip ) {
			$result['ships_bytes'] += $size;
			$result['ships_files']++;
		}
	}

	return $result;
}

/**
 * Format bytes the same way the release constant should read.
 */
function bbsm_format( $bytes ) {
	if ( $bytes >= 1048576 ) {
		return round( $bytes / 1048576, 1 ) . ' MB';
	}
	return round( $bytes / 1024 ) . ' KB';
}

add_action( 'admin_menu', function() {
	add_management_page(
		'Plugin Size Meter',
		'Plugin Size Meter',
		'manage_options',
		'bb-size-meter',
		'bbsm_render_screen'
	);
} );

function bbsm_render_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$plugin_root = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins';
	$folders     = array();

	foreach ( glob( $plugin_root . '/*', GLOB_ONLYDIR ) as $dir ) {
		$folders[ basename( $dir ) ] = $dir;
	}
	ksort( $folders );

	$selected = isset( $_GET['bbsm_plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['bbsm_plugin'] ) ) : '';
	?>
	<div class="wrap">
		<h1>Plugin Size Meter</h1>
		<p style="max-width:760px; color:#646970;">
			<strong>Ships</strong> excludes <code><?php echo esc_html( implode( '</code>, <code>', bbsm_excluded() ) ); ?></code>
			&mdash; roughly what ends up in a release zip. <strong>On disk</strong> counts everything in the folder,
			which is why a git-cloned copy reads much larger.
		</p>

		<table class="wp-list-table widefat striped" style="max-width:900px;">
			<thead>
				<tr>
					<th style="width:40%;">Plugin folder</th>
					<th style="width:20%;">Ships</th>
					<th style="width:20%;">On disk</th>
					<th style="width:20%;">Files</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $folders as $name => $dir ) :
					$m = bbsm_measure( $dir );
					$is_selected = ( $selected === $name );
					?>
					<tr<?php echo $is_selected ? ' style="background:#f0f6fc;"' : ''; ?>>
						<td>
							<a href="<?php echo esc_url( add_query_arg( 'bbsm_plugin', $name ) ); ?>">
								<?php echo esc_html( $name ); ?>
							</a>
						</td>
						<td><strong><?php echo esc_html( bbsm_format( $m['ships_bytes'] ) ); ?></strong></td>
						<td style="color:#646970;"><?php echo esc_html( bbsm_format( $m['all_bytes'] ) ); ?></td>
						<td style="color:#646970;"><?php echo esc_html( number_format_i18n( $m['ships_files'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $selected && isset( $folders[ $selected ] ) ) :
			$m    = bbsm_measure( $folders[ $selected ] );
			$size = bbsm_format( $m['ships_bytes'] );
			?>
			<h2 style="margin-top:28px;">Constant for <code><?php echo esc_html( $selected ); ?></code></h2>
			<p style="color:#646970; margin-bottom:8px;">Paste this next to your version constant, then bump both together.</p>
			<textarea readonly onclick="this.select();" style="width:100%; max-width:900px; font-family:monospace; font-size:13px; padding:10px;" rows="2">define('BARE_BONES_SEO_SIZE', '<?php echo esc_textarea( $size ); ?>');</textarea>

			<table class="widefat" style="max-width:520px; margin-top:16px;">
				<tr><td>Ships</td><td><strong><?php echo esc_html( $size ); ?></strong> (<?php echo esc_html( number_format_i18n( $m['ships_bytes'] ) ); ?> bytes)</td></tr>
				<tr><td>On disk</td><td><?php echo esc_html( bbsm_format( $m['all_bytes'] ) ); ?> (<?php echo esc_html( number_format_i18n( $m['all_files'] ) ); ?> files)</td></tr>
				<tr><td>Excluded</td><td><?php echo esc_html( number_format_i18n( $m['all_files'] - $m['ships_files'] ) ); ?> files</td></tr>
			</table>
		<?php endif; ?>
	</div>
	<?php
}

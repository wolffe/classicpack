<?php
// phpcs:disable WordPress.WP.AlternativeFunctions -- Backup streams SQL dumps and gzip data outside WP_Filesystem.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- tar archives require exec().

function classicpack_backup_compress( $source, $level = 9 ) {
	$cfg   = function_exists( 'classicpack_backup_get_options' ) ? classicpack_backup_get_options() : [ 'gzip_lvl' => 1 ];
	$level = max( 1, min( 9, (int) $cfg['gzip_lvl'] ) );

	$dest  = $source . '.gz';
	$mode  = 'wb' . $level;
	$error = false;
	if ( $fp_out = gzopen( $dest, $mode ) ) {
		if ( $fp_in = fopen( $source, 'rb' ) ) {
			while ( ! feof( $fp_in ) ) {
				$chunk = fread( $fp_in, 1024 * 512 );
				// Fewer bytes written than read means a full disk.
				if ( false === $chunk || gzwrite( $fp_out, $chunk ) !== strlen( $chunk ) ) {
					$error = true;
					break;
				}
			}
			fclose( $fp_in );
		} else {
			$error = true;
		}
		if ( ! gzclose( $fp_out ) ) {
			$error = true;
		}
	} else {
		$error = true;
	}
	if ( $error ) {
		if ( is_file( $dest ) ) {
			unlink( $dest );
		}
		return false;
	}
	return $dest;
}

/**
 * Format one value for an INSERT statement in the database dump.
 *
 * @param string|null $value       Value as returned by the database.
 * @param string      $column_type Column type from SHOW COLUMNS, e.g. "varchar(191)".
 * @return string SQL literal.
 */
function classicpack_backup_sql_value( $value, $column_type ) {
	global $wpdb;

	if ( null === $value ) {
		return 'NULL';
	}

	$value = (string) $value;

	// Only number columns go unquoted. A number in a text column (a phone number, "1e5") must stay text,
	// or the database converts it and drops leading zeros.
	if ( is_numeric( $value ) && preg_match( '/^(?:(?:tiny|small|medium|big)?int|decimal|numeric|float|double|real|bit|year)\b/i', $column_type ) ) {
		return $value;
	}

	// Binary data is written as hex, so the connection's character set can't change it.
	if ( '' !== $value && preg_match( '/^(?:(?:var)?binary|(?:tiny|medium|long)?blob)\b/i', $column_type ) ) {
		return '0x' . bin2hex( $value );
	}

	// esc_sql() swaps every % for a random token that only $wpdb->query() swaps back. The dump is written
	// to a file, so it has to be swapped back here.
	return "'" . $wpdb->remove_placeholder_escape( esc_sql( $value ) ) . "'";
}

/**
 * Run a read query for the dump. A failed query stops the backup, so it can't be mistaken for an empty table.
 *
 * @param string $sql Query.
 * @return array<int,array<string,string|null>> Rows.
 * @throws RuntimeException When the query fails.
 */
function classicpack_backup_read_rows( $sql ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Callers escape table names and prepare values.
	$rows = $wpdb->get_results( $sql, ARRAY_A );

	if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
		/* translators: %s: error message from the database */
		throw new RuntimeException( sprintf( __( 'The database returned an error: %s', 'classicpack' ), $wpdb->last_error ) );
	}
	return $rows;
}

/**
 * Write text to the open dump file.
 *
 * @param resource $handle Open file.
 * @param string   $text   Text to write.
 * @return void
 * @throws RuntimeException When not everything was written.
 */
function classicpack_backup_write( $handle, $text ) {
	if ( fwrite( $handle, $text ) !== strlen( $text ) ) {
		throw new RuntimeException( __( 'The backup file could not be written. The disk may be full.', 'classicpack' ) );
	}
}

/**
 * Save the database to a file. When anything goes wrong, the unfinished file is deleted.
 *
 * @param string $file   Path of the .sql file.
 * @param string $action Not used.
 * @return true|WP_Error
 */
function classicpack_backup_exec( $file, $action ) {
	global $wpdb;

	$handle = fopen( $file, 'wb' );

	if ( ! $handle ) {
		return new WP_Error( 'db_dump', sprintf( __( 'Could not open %s for writing.', 'classicpack' ), $file ) );
	}

	$error = '';
	try {
		classicpack_backup_write_dump( $handle );
	} catch ( Throwable $problem ) {
		$error = $problem->getMessage();
	}

	$wpdb->query( 'COMMIT' );
	// Closing writes the last bytes, so it can fail on a full disk too.
	if ( ! fclose( $handle ) && '' === $error ) {
		$error = __( 'The backup file could not be written. The disk may be full.', 'classicpack' );
	}

	if ( '' === $error ) {
		$cfg = function_exists( 'classicpack_backup_get_options' ) ? classicpack_backup_get_options() : [ 'compression' => 'none' ];
		if ( $cfg['compression'] !== 'gz' ) {
			return true;
		}
		if ( classicpack_backup_compress( $file ) === false ) {
			$error = __( 'Could not compress the database backup.', 'classicpack' );
		}
	}

	// After an error, or when the compressed copy has taken its place.
	unlink( $file );

	return '' === $error ? true : new WP_Error( 'db_dump', $error );
}

/**
 * Write all tables to the open dump file.
 *
 * @param resource $handle Open file.
 * @return void
 * @throws RuntimeException When something can't be read or written.
 */
function classicpack_backup_write_dump( $handle ) {
	global $wpdb;

	// The character set this connection really uses, which can differ from DB_CHARSET.
	$charset = (string) $wpdb->get_var( 'SELECT @@character_set_client' );
	$charset = preg_match( '/^\w+$/', $charset ) ? $charset : DB_CHARSET;

	classicpack_backup_write( $handle, "/**\n" );
	classicpack_backup_write( $handle, " * SQL Dump created with ClassicPack Backup\n" );
	classicpack_backup_write( $handle, " *\n" );
	classicpack_backup_write( $handle, " */\n\n" );

	classicpack_backup_write( $handle, "/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;\n" );
	classicpack_backup_write( $handle, "/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;\n" );
	classicpack_backup_write( $handle, "/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;\n" );
	classicpack_backup_write( $handle, '/*!40101 SET NAMES ' . $charset . " */;\n" );
	classicpack_backup_write( $handle, "/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;\n" );
	classicpack_backup_write( $handle, "/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;\n" );
	classicpack_backup_write( $handle, "/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;\n\n" );

	// Views are left out: they hold no data, and restoring them as tables fails.
	$tables = [];
	foreach ( classicpack_backup_read_rows( 'SHOW FULL TABLES' ) as $row ) {
		list( $table, $kind ) = array_values( $row );
		if ( 'BASE TABLE' === $kind ) {
			$tables[] = (string) $table;
		}
	}

	if ( empty( $tables ) ) {
		throw new RuntimeException( __( 'There are no tables in the database.', 'classicpack' ) );
	}

	// Read every InnoDB table as it is now, so changes made while the dump runs can't shift rows between batches.
	$wpdb->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
	$wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' );
	$connection = $wpdb->get_var( 'SELECT CONNECTION_ID()' );

	foreach ( $tables as $table ) {
		$table_sql = esc_sql( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Table name from SHOW TABLES, escaped with esc_sql().
		$create = classicpack_backup_read_rows( "SHOW CREATE TABLE `{$table_sql}`" )[0]['Create Table'] ?? '';
		if ( '' === $create ) {
			/* translators: %s: database table name */
			throw new RuntimeException( sprintf( __( 'The structure of the table %s could not be read.', 'classicpack' ), $table ) );
		}
		$myisam = strpos( $create, 'MyISAM' );

		classicpack_backup_write( $handle, '/* Dump of table `' . $table . "`\n" );
		classicpack_backup_write( $handle, " * ------------------------------------------------------------*/\n\n" );

		classicpack_backup_write( $handle, 'DROP TABLE IF EXISTS `' . $table . "`;\n\n" . $create . ";\n\n" );

		// Column types decide how each value is written. Generated columns are calculated by the database and can't be inserted.
		$column_types = [];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql().
		foreach ( classicpack_backup_read_rows( "SHOW COLUMNS FROM `{$table_sql}`" ) as $column ) {
			if ( ! preg_match( '/\b(?:VIRTUAL|STORED|PERSISTENT) GENERATED\b|^(?:VIRTUAL|PERSISTENT)$/i', $column['Extra'] ) ) {
				$column_types[ $column['Field'] ] = $column['Type'];
			}
		}

		// Sort by primary key, so no row is missed or repeated between batches.
		$order_columns = [];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql().
		foreach ( classicpack_backup_read_rows( "SHOW KEYS FROM `{$table_sql}` WHERE Key_name = 'PRIMARY'" ) as $key_part ) {
			$order_columns[ (int) $key_part['Seq_in_index'] ] = '`' . str_replace( '`', '``', $key_part['Column_name'] ) . '`';
		}
		ksort( $order_columns );
		$order_by = $order_columns ? ' ORDER BY ' . implode( ', ', $order_columns ) : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql(). Order columns are quoted key names.
		$data = classicpack_backup_read_rows( "SELECT * FROM `{$table_sql}`{$order_by} LIMIT 1000" );
		if ( ! empty( $data ) ) {
			classicpack_backup_write( $handle, 'LOCK TABLES `' . $table . "` WRITE;\n" );
			if ( false !== $myisam ) {
				classicpack_backup_write( $handle, '/*!40000 ALTER TABLE `' . $table . "` DISABLE KEYS */;\n\n" );
			}

			$offset = 0;
			do {
				foreach ( $data as $entry ) {
					$insert = [];
					foreach ( array_intersect_key( $entry, $column_types ) as $column_name => $value ) {
						// Quoted names, so columns called "key" or "order" don't break the restore.
						$insert[ '`' . str_replace( '`', '``', $column_name ) . '`' ] = classicpack_backup_sql_value( $value, $column_types[ $column_name ] );
					}
					classicpack_backup_write( $handle, 'INSERT INTO `' . $table . '` (' . implode( ', ', array_keys( $insert ) ) . ') VALUES (' . implode( ', ', $insert ) . ");\n" );
				}

				$offset += 1000;
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql(). Order columns are quoted key names. Offset is a %d placeholder.
				$data = classicpack_backup_read_rows( $wpdb->prepare( "SELECT * FROM `{$table_sql}`{$order_by} LIMIT %d, 1000", $offset ) );
			} while ( ! empty( $data ) );

			if ( false !== $myisam ) {
				classicpack_backup_write( $handle, "\n/*!40000 ALTER TABLE `" . $table . '` ENABLE KEYS */;' );
			}
			classicpack_backup_write( $handle, "\nUNLOCK TABLES;\n\n" );
		}
	}

	// WordPress opens a lost connection again without a word, but the snapshot is gone.
	if ( $wpdb->get_var( 'SELECT CONNECTION_ID()' ) !== $connection ) {
		throw new RuntimeException( __( 'The connection to the database was lost during the backup.', 'classicpack' ) );
	}

	classicpack_backup_write( $handle, "/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;\n" );
	classicpack_backup_write( $handle, "/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n" );
	classicpack_backup_write( $handle, "/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;\n" );
	classicpack_backup_write( $handle, "/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;\n" );
	classicpack_backup_write( $handle, "/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;\n" );
	classicpack_backup_write( $handle, "/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;\n" );
}

function classicpack_backup_tar_available() {
	if ( ! function_exists( 'exec' ) ) {
		return false;
	}
	exec( 'tar --version 2>&1', $output, $return_var );
	return $return_var === 0;
}

function classicpack_backup_files_archive_basename( $date, $key ) {
	return 'Files_Backup_' . $date . '_' . $key . '.tar.gz';
}

function classicpack_backup_export_exclude_pattern( $export_dir ) {
	$export_dir = wp_normalize_path( $export_dir );
	$abspath    = trailingslashit( wp_normalize_path( ABSPATH ) );
	if ( $export_dir === '' || strpos( $export_dir, $abspath ) !== 0 ) {
		return '';
	}
	return ltrim( substr( $export_dir, strlen( $abspath ) ), '/\\' );
}

function classicpack_backup_list_root_files() {
	$files   = [];
	$abspath = wp_normalize_path( ABSPATH );
	$entries = scandir( $abspath );
	if ( $entries === false ) {
		return $files;
	}
	foreach ( $entries as $name ) {
		if ( $name === '.' || $name === '..' ) {
			continue;
		}
		$path = $abspath . '/' . $name;
		if ( is_file( $path ) ) {
			$files[] = $name;
		}
	}
	sort( $files );
	return $files;
}

function classicpack_backup_create_content_archive( $destination_path, $export_dir = '' ) {
	if ( ! classicpack_backup_tar_available() ) {
		return false;
	}
	$parent = dirname( $destination_path );
	if ( ! is_dir( $parent ) || ! is_writable( $parent ) ) {
		return false;
	}
	if ( $export_dir === '' && function_exists( 'classicpack_backup_get_options' ) ) {
		$export_dir = classicpack_backup_get_options()['export_dir'];
	}

	$abspath          = trailingslashit( wp_normalize_path( ABSPATH ) );
	$content_dir_path = wp_normalize_path( WP_CONTENT_DIR );
	if ( strpos( $content_dir_path, $abspath ) === 0 ) {
		$tar_content_base = rtrim( $abspath, '/' );
		$content_relative = ltrim( substr( $content_dir_path, strlen( $abspath ) ), '/\\' );
	} else {
		$tar_content_base = wp_normalize_path( dirname( WP_CONTENT_DIR ) );
		$content_relative = basename( WP_CONTENT_DIR );
	}

	$exclude    = classicpack_backup_export_exclude_pattern( $export_dir );
	$root_files = classicpack_backup_list_root_files();
	$parts      = [ 'tar', '-czf', escapeshellarg( $destination_path ) ];
	$parts[]    = '-C';
	$parts[]    = escapeshellarg( $tar_content_base );
	if ( $exclude !== '' ) {
		$parts[] = '--exclude';
		$parts[] = escapeshellarg( $exclude );
	}
	$parts[] = escapeshellarg( $content_relative );
	if ( ! empty( $root_files ) ) {
		$parts[] = '-C';
		$parts[] = escapeshellarg( $abspath );
		foreach ( $root_files as $file ) {
			$parts[] = escapeshellarg( $file );
		}
	}
	$return_var = 1;
	exec( implode( ' ', $parts ), $output, $return_var );
	if ( $return_var === 0 && is_file( $destination_path ) ) {
		return $destination_path;
	}
	// Half an archive must not show up as a backup.
	if ( is_file( $destination_path ) ) {
		unlink( $destination_path );
	}
	return false;
}

function classicpack_backup_is_rotatable_backup_file( $filename ) {
	if ( $filename === '.' || $filename === '..' ) {
		return false;
	}
	if ( preg_match( '/^Backup_.+\.sql(\.gz)?$/i', $filename ) ) {
		return true;
	}
	if ( preg_match( '/^Files_Backup_.+\.tar\.gz$/i', $filename ) ) {
		return true;
	}
	if ( preg_match( '/^backup_.+\.tar\.gz$/i', $filename ) ) {
		return true;
	}
	return false;
}

/**
 * Address that sends a backup to a logged-in administrator. The folder itself is closed to visitors.
 *
 * @param string $file_path  Path of the backup.
 * @param string $export_dir Not used.
 * @return string
 */
function classicpack_backup_get_backup_download_url( $file_path, $export_dir ) {
	return add_query_arg(
		[
			'action'   => 'classicpack_backup_download',
			'file'     => rawurlencode( basename( $file_path ) ),
			'_wpnonce' => wp_create_nonce( 'classicpack_backup_download' ),
		],
		admin_url( 'admin-post.php' )
	);
}

/**
 * Send a backup file to the browser (admin_post_classicpack_backup_download hook).
 *
 * @return void
 */
function classicpack_backup_handle_download() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to download backups.', 'classicpack' ), '', [ 'response' => 403 ] );
	}
	check_admin_referer( 'classicpack_backup_download' );

	require_once CLASSICPACK_BACKUP_PATH . '/inc/restore.php';

	$name   = isset( $_GET['file'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['file'] ) ) : '';
	$path   = classicpack_backup_resolve_backup_path( $name, (string) classicpack_backup_get_options()['export_dir'] );
	$handle = $path !== '' ? fopen( $path, 'rb' ) : false;
	if ( ! $handle ) {
		wp_die( esc_html__( 'This backup does not exist.', 'classicpack' ), '', [ 'response' => 404 ] );
	}

	set_time_limit( 0 );
	// Output buffers would hold the whole file in memory.
	while ( ob_get_level() && ob_end_clean() ) {
		continue;
	}

	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	if ( ! ini_get( 'zlib.output_compression' ) ) {
		header( 'Content-Length: ' . filesize( $path ) );
	}

	while ( ! feof( $handle ) ) {
		echo fread( $handle, 1024 * 1024 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw bytes of the backup.
		flush();
	}
	fclose( $handle );
	exit;
}

function classicpack_backup_log_type_label( $type ) {
	if ( $type === 'files' ) {
		return __( 'Files', 'classicpack' );
	}
	return __( 'Database', 'classicpack' );
}

/**
 * Delete old backups. Call it after a new backup has succeeded, so a failed one never leaves the site without any.
 *
 * @param array<string,mixed> $cfg     Options.
 * @param int                 $timenow Time the new backup was started.
 * @param string              $type    Only this type: "database" or "files".
 * @return int Number of files deleted.
 */
function classicpack_backup_rotate( $cfg, $timenow, $type ) {
	$removed = 0;

	if ( (int) $cfg['rotate'] < 0 ) {
		return $removed;
	}

	$compare = 86400 * (int) $cfg['rotate'];
	$dir     = $cfg['export_dir'];
	if ( ! is_dir( $dir ) || ! ( $handle = opendir( $dir ) ) ) {
		return $removed;
	}

	$file = readdir( $handle );
	while ( false !== $file ) {
		$file_type = preg_match( '/\.tar\.gz$/i', $file ) ? 'files' : 'database';
		if ( $file_type === $type && classicpack_backup_is_rotatable_backup_file( $file ) ) {
			$path = $dir . '/' . $file;
			if ( is_file( $path ) ) {
				$mtime = filemtime( $path );
				if ( $mtime !== false && $timenow > $mtime + $compare && unlink( $path ) ) {
					++$removed;
				}
			}
		}
		$file = readdir( $handle );
	}
	closedir( $handle );
	return $removed;
}

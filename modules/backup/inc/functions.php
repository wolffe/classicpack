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
				gzwrite( $fp_out, fread( $fp_in, 1024 * 512 ) );
			}
			fclose( $fp_in );
		} else {
			$error = true;
		}
		gzclose( $fp_out );
	} else {
		$error = true;
	}
	if ( $error ) {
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

function classicpack_backup_exec( $file, $action ) {
	global $wpdb;

	$handle = fopen( $file, 'wb' );

	if ( ! $handle ) {
		return new WP_Error( 'db_dump', sprintf( __( 'Could not open %s for writing.', 'classicpack' ), $file ) );
	}

	fwrite( $handle, "/**\n" );
	fwrite( $handle, " * SQL Dump created with ClassicPack Backup\n" );
	fwrite( $handle, " *\n" );
	fwrite( $handle, " */\n\n" );

	fwrite( $handle, "/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;\n" );
	fwrite( $handle, "/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;\n" );
	fwrite( $handle, "/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;\n" );
	fwrite( $handle, '/*!40101 SET NAMES ' . DB_CHARSET . " */;\n" );
	fwrite( $handle, "/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;\n" );
	fwrite( $handle, "/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;\n" );
	fwrite( $handle, "/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;\n\n" );

	$tables = $wpdb->get_results( 'SHOW TABLES', ARRAY_A );

	if ( empty( $tables ) ) {
		fclose( $handle );
		return new WP_Error( 'db_dump', __( 'There are no tables in the database.', 'classicpack' ) );
	}

	// Read every InnoDB table as it is now, so changes made while the dump runs can't shift rows between batches.
	$wpdb->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT' );

	foreach ( $tables as $table_array ) {
		$table     = (string) current( $table_array );
		$table_sql = esc_sql( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Table name from SHOW TABLES, escaped with esc_sql().
		$create = $wpdb->get_var( "SHOW CREATE TABLE `{$table_sql}`", 1 );
		$myisam = strpos( $create, 'MyISAM' );

		fwrite( $handle, '/* Dump of table `' . $table . "`\n" );
		fwrite( $handle, " * ------------------------------------------------------------*/\n\n" );

		fwrite( $handle, 'DROP TABLE IF EXISTS `' . $table . "`;\n\n" . $create . ";\n\n" );

		// Column types decide how each value is written. Generated columns are calculated by the database and can't be inserted.
		$column_types = [];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql().
		foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM `{$table_sql}`", ARRAY_A ) as $column ) {
			if ( ! preg_match( '/\b(?:VIRTUAL|STORED|PERSISTENT) GENERATED\b|^(?:VIRTUAL|PERSISTENT)$/i', $column['Extra'] ) ) {
				$column_types[ $column['Field'] ] = $column['Type'];
			}
		}

		// Sort by primary key, so no row is missed or repeated between batches.
		$order_columns = [];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql().
		foreach ( (array) $wpdb->get_results( "SHOW KEYS FROM `{$table_sql}` WHERE Key_name = 'PRIMARY'", ARRAY_A ) as $key_part ) {
			$order_columns[ (int) $key_part['Seq_in_index'] ] = '`' . str_replace( '`', '``', $key_part['Column_name'] ) . '`';
		}
		ksort( $order_columns );
		$order_by = $order_columns ? ' ORDER BY ' . implode( ', ', $order_columns ) : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql(). Order columns are quoted key names.
		$data = $wpdb->get_results( "SELECT * FROM `{$table_sql}`{$order_by} LIMIT 1000", ARRAY_A );
		if ( ! empty( $data ) ) {
			fwrite( $handle, 'LOCK TABLES `' . $table . "` WRITE;\n" );
			if ( false !== $myisam ) {
				fwrite( $handle, '/*!40000 ALTER TABLE `' . $table . "` DISABLE KEYS */;\n\n" );
			}

			$offset = 0;
			do {
				foreach ( $data as $entry ) {
					$insert = [];
					foreach ( array_intersect_key( $entry, $column_types ) as $column_name => $value ) {
						// Quoted names, so columns called "key" or "order" don't break the restore.
						$insert[ '`' . str_replace( '`', '``', $column_name ) . '`' ] = classicpack_backup_sql_value( $value, $column_types[ $column_name ] );
					}
					fwrite( $handle, 'INSERT INTO `' . $table . '` (' . implode( ', ', array_keys( $insert ) ) . ') VALUES (' . implode( ', ', $insert ) . ");\n" );
				}

				$offset += 1000;
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from SHOW TABLES, escaped with esc_sql(). Order columns are quoted key names. Offset is a %d placeholder.
				$data = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_sql}`{$order_by} LIMIT %d, 1000", $offset ), ARRAY_A );
			} while ( ! empty( $data ) );

			if ( false !== $myisam ) {
				fwrite( $handle, "\n/*!40000 ALTER TABLE `" . $table . '` ENABLE KEYS */;' );
			}
			fwrite( $handle, "\nUNLOCK TABLES;\n\n" );
		}
	}

	$wpdb->query( 'COMMIT' );

	fwrite( $handle, "/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;\n" );
	fwrite( $handle, "/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n" );
	fwrite( $handle, "/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;\n" );
	fwrite( $handle, "/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;\n" );
	fwrite( $handle, "/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;\n" );
	fwrite( $handle, "/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;\n" );

	fclose( $handle );

	$cfg = function_exists( 'classicpack_backup_get_options' ) ? classicpack_backup_get_options() : [ 'compression' => 'none' ];
	if ( $cfg['compression'] === 'gz' ) {
		$compressed = classicpack_backup_compress( $file );
		if ( $compressed === false ) {
			return new WP_Error( 'db_dump', __( 'Could not compress the database backup.', 'classicpack' ) );
		}
		unlink( $file );
	}

	return true;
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

function classicpack_backup_get_backup_download_url( $file_path, $export_dir ) {
	$file_path   = wp_normalize_path( $file_path );
	$content_dir = wp_normalize_path( WP_CONTENT_DIR );
	if ( strpos( $file_path, $content_dir ) === 0 ) {
		$relative = ltrim( substr( $file_path, strlen( $content_dir ) ), '/\\' );
		return content_url( $relative );
	}
	return '';
}

function classicpack_backup_log_type_label( $type ) {
	if ( $type === 'files' ) {
		return __( 'Files', 'classicpack' );
	}
	return __( 'Database', 'classicpack' );
}

function classicpack_backup_rotate( $cfg, $timenow ) {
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
		if ( classicpack_backup_is_rotatable_backup_file( $file ) ) {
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

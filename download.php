<?php
defined( 'ABSPATH' ) || exit;

function intraflow_promotion_managed_download_directory() {
    $site = substr( hash( 'sha256', home_url( '/' ) ), 0, 12 );
    return dirname( untrailingslashit( ABSPATH ) ) . '/.promoties-downloads/' . $site;
}

function intraflow_promotion_managed_download_path() {
    $paths = glob( intraflow_promotion_managed_download_directory() . '/*', GLOB_NOSORT ) ?: array();
    foreach ( $paths as $path ) {
        if ( ! is_link( $path ) && is_file( $path ) && strcasecmp( pathinfo( $path, PATHINFO_EXTENSION ), 'zip' ) === 0 ) {
            return $path;
        }
    }
    return '';
}

function intraflow_promotion_download_filename( $url ) {
    if ( $url === intraflow_promotion_managed_download_url() ) {
        $path = intraflow_promotion_managed_download_path();
        return $path ? basename( $path ) : '';
    }
    $name = rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
    return strcasecmp( pathinfo( $name, PATHINFO_EXTENSION ), 'zip' ) === 0 ? $name : '';
}

function intraflow_promotion_managed_download_url() {
    return add_query_arg( 'action', 'intraflow_promotion_download', admin_url( 'admin-post.php' ) );
}

function intraflow_promotion_replace_download( $file ) {
    if ( ! current_user_can( 'upload_files' ) ) {
        return new WP_Error( 'promotion_upload_permission', 'Je hebt geen rechten om bestanden te uploaden.' );
    }
    if ( ! is_array( $file ) || ( $file['error'] ?? null ) !== UPLOAD_ERR_OK || ! is_string( $file['name'] ?? null )
        || ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] )
        || strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) !== 'zip' ) {
        return new WP_Error( 'promotion_upload_invalid', 'Kies een ZIP-bestand dat binnen de uploadlimiet van WordPress past.' );
    }
    if ( ! class_exists( 'ZipArchive' ) ) {
        return new WP_Error( 'promotion_upload_zip', 'De PHP ZIP-extensie is niet beschikbaar.' );
    }
    $zip = new ZipArchive();
    if ( $zip->open( $file['tmp_name'], ZipArchive::CHECKCONS | ZipArchive::RDONLY ) !== true ) {
        return new WP_Error( 'promotion_upload_invalid_zip', 'Het bestand kon niet als geldige ZIP worden geopend.' );
    }
    $has_files = $zip->numFiles > 0;
    $zip->close();
    if ( ! $has_files ) {
        return new WP_Error( 'promotion_upload_empty', 'De ZIP bevat geen bestanden.' );
    }
    $name = $file['name'];
    if ( $name[0] === '.' || strlen( $name ) > 255 || preg_match( '~[\\\\/\x00-\x1f\x7f]~', $name ) || wp_check_invalid_utf8( $name ) !== $name ) {
        return new WP_Error( 'promotion_upload_filename', 'Gebruik een geldige ZIP-bestandsnaam zonder pad of stuurtekens.' );
    }
    $dir = intraflow_promotion_managed_download_directory();
    $path = $dir . '/' . $name;
    if ( is_link( dirname( $dir ) ) || is_link( $dir ) || is_link( $path ) || ! wp_mkdir_p( $dir ) ) {
        return new WP_Error( 'promotion_upload_directory', 'De opslagmap voor de download is niet beschikbaar.' );
    }
    $staged = tempnam( $dir, '.upload-' );
    if ( ! $staged || dirname( $staged ) !== $dir ) {
        if ( $staged ) {
            unlink( $staged );
        }
        return new WP_Error( 'promotion_upload_stage', 'De ZIP kon niet tijdelijk worden opgeslagen.' );
    }
    $lock = fopen( $dir . '/.upload-lock', 'c' );
    try {
        if ( ! $lock || ! flock( $lock, LOCK_EX ) ) {
            return new WP_Error( 'promotion_upload_lock', 'De download is tijdelijk bezet. Probeer het opnieuw.' );
        }
        $previous = intraflow_promotion_managed_download_path();
        if ( ! move_uploaded_file( $file['tmp_name'], $staged ) || ! chmod( $staged, 0600 ) || ! rename( $staged, $path ) ) {
            return new WP_Error( 'promotion_upload_replace', 'De download kon niet worden vervangen.' );
        }
        if ( $previous && $previous !== $path && ! unlink( $previous ) ) {
            unlink( $path );
            return new WP_Error( 'promotion_upload_cleanup', 'De vorige ZIP kon niet worden verwijderd. De bestaande download is behouden.' );
        }
        return true;
    } finally {
        if ( $lock ) {
            fclose( $lock );
        }
        if ( is_file( $staged ) ) {
            unlink( $staged );
        }
    }
}

function intraflow_promotion_serve_download() {
    $lock_path = intraflow_promotion_managed_download_directory() . '/.upload-lock';
    $lock = is_file( $lock_path ) ? fopen( $lock_path, 'r' ) : false;
    if ( $lock ) {
        flock( $lock, LOCK_SH );
    }
    $path = intraflow_promotion_managed_download_path();
    $stream = $path && is_readable( $path ) ? fopen( $path, 'rb' ) : false;
    if ( $lock ) {
        fclose( $lock );
    }
    if ( ! $stream ) {
        wp_die( 'Er is nog geen ZIP geüpload.', '', array( 'response' => 404 ) );
    }
    $file = fstat( $stream );
    nocache_headers();
    header( 'Content-Type: application/zip' );
    header( 'X-Content-Type-Options: nosniff' );
    $name = basename( $path );
    $ascii = preg_replace( '/[^A-Za-z0-9._ -]/', '_', $name );
    header( 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
    if ( $file ) {
        header( 'Content-Length: ' . $file['size'] );
    }
    if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'HEAD' ) {
        fpassthru( $stream );
    }
    fclose( $stream );
    exit;
}

add_action( 'admin_post_intraflow_promotion_download', 'intraflow_promotion_serve_download' );
add_action( 'admin_post_nopriv_intraflow_promotion_download', 'intraflow_promotion_serve_download' );

<?php
defined( 'ABSPATH' ) || exit;

function intraflow_promotion_backup_options() {
    return array(
        'intraflow_promotion_page' => 0,
        'intraflow_promotion_theme' => 'normaal',
        'intraflow_promotion_text' => array(),
        'intraflow_promotion_campaigns' => array(),
        'intraflow_promotion_archived' => array(),
        'intraflow_promotion_destinations' => array(),
        'intraflow_promotion_campaign_destinations' => array(),
        'intraflow_promotion_retired' => array(),
        'intraflow_promotion_designs' => array(),
    );
}

function intraflow_promotion_backup_directory() {
    // Keep archives beside the WordPress document root, outside public URLs.
    return dirname( untrailingslashit( ABSPATH ) ) . '/.backup';
}

function intraflow_promotion_backup_prefix() {
    return 'promoties-' . substr( hash( 'sha256', home_url( '/' ) ), 0, 12 ) . '-';
}

function intraflow_promotion_backup_files() {
    $files = array();
    $dir = intraflow_promotion_backup_directory();
    if ( is_link( $dir ) ) {
        return $files;
    }
    $prefix = intraflow_promotion_backup_prefix();
    foreach ( glob( $dir . '/' . $prefix . '*.zip' ) ?: array() as $path ) {
        $name = basename( $path );
        if ( ! is_link( $path ) && is_file( $path ) && preg_match( '/^' . preg_quote( $prefix, '/' ) . '[0-9]{8}-[0-9]{6}-[a-z0-9]{8}\.zip$/D', $name ) ) {
            $files[ $name ] = $path;
        }
    }
    krsort( $files );
    return $files;
}

function intraflow_promotion_backup_create() {
    global $wpdb;
    $dir = intraflow_promotion_backup_directory();
    if ( is_link( $dir ) || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) || ! is_writable( $dir ) ) {
        throw new RuntimeException( 'De map .backup buiten de webroot is niet schrijfbaar.' );
    }
    $table = $wpdb->prefix . 'intraflow_promotion_counts';
    $snapshot = array( 'format' => 1, 'site' => home_url( '/' ), 'options' => array(), 'statistics' => array() );
    foreach ( intraflow_promotion_backup_options() as $key => $default ) {
        $snapshot['options'][ $key ] = get_option( $key, $default );
    }
    $snapshot['statistics'] = $wpdb->get_results( "SELECT day,campaign,event,total FROM $table ORDER BY day,campaign,event", ARRAY_A );
    if ( $wpdb->last_error ) {
        throw new RuntimeException( 'De statistieken konden niet worden gelezen.' );
    }
    $json = wp_json_encode( $snapshot );
    if ( ! is_string( $json ) || strlen( $json ) > 64 * 1024 * 1024 ) {
        throw new RuntimeException( 'De back-upgegevens konden niet worden verpakt.' );
    }
    $name = intraflow_promotion_backup_prefix() . gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 8, false ) ) . '.zip';
    $temporary = tempnam( $dir, '.promoties-' );
    if ( ! $temporary || dirname( $temporary ) !== $dir ) {
        throw new RuntimeException( 'Het tijdelijke back-upbestand kon niet worden gemaakt.' );
    }
    try {
        $zip = new ZipArchive();
        if ( $zip->open( $temporary, ZipArchive::OVERWRITE ) !== true ) {
            throw new RuntimeException( 'Het ZIP-bestand kon niet worden geopend.' );
        }
        $added = $zip->addFromString( 'promoties.json', $json );
        if ( ! $zip->close() || ! $added || ! chmod( $temporary, 0600 ) || ! rename( $temporary, $dir . '/' . $name ) ) {
            throw new RuntimeException( 'Het ZIP-bestand kon niet worden opgeslagen.' );
        }
    } finally {
        if ( is_file( $temporary ) ) {
            unlink( $temporary );
        }
    }
}

function intraflow_promotion_backup_restore( $path ) {
    global $wpdb;
    $zip = new ZipArchive();
    if ( $zip->open( $path, ZipArchive::RDONLY ) !== true ) {
        throw new RuntimeException( 'Deze back-up kon niet worden geopend.' );
    }
    try {
        $entry = $zip->statName( 'promoties.json' );
        $snapshot = $entry && $entry['size'] <= 64 * 1024 * 1024
            ? json_decode( $zip->getFromName( 'promoties.json' ), true ) : null;
    } finally {
        $zip->close();
    }
    $defaults = intraflow_promotion_backup_options();
    if ( ( $snapshot['format'] ?? null ) !== 1 || ( $snapshot['site'] ?? '' ) !== home_url( '/' )
        || ! is_array( $snapshot['options'] ?? null ) || ! is_array( $snapshot['statistics'] ?? null )
        || array_diff_key( array_slice( $defaults, 0, 5, true ), $snapshot['options'] ) ) {
        throw new RuntimeException( 'Deze ZIP bevat geen geldige Promoties-back-up voor deze website.' );
    }
    $options = array_intersect_key( $snapshot['options'], $defaults ) + $defaults;
    if ( ! is_string( $options['intraflow_promotion_theme'] ) || ! preg_match( '/^[a-z0-9-]+$/D', $options['intraflow_promotion_theme'] )
        || ! is_scalar( $options['intraflow_promotion_page'] )
        || ! ctype_digit( (string) $options['intraflow_promotion_page'] ) ) {
        throw new RuntimeException( 'De instellingen in deze back-up zijn ongeldig.' );
    }
    foreach ( $defaults as $key => $default ) {
        if ( $key === 'intraflow_promotion_designs' ) {
            if ( ! is_array( $options[ $key ] ) ) {
                throw new RuntimeException( 'De vormgevingen in deze back-up zijn ongeldig.' );
            }
            foreach ( $options[ $key ] as $design ) {
                if ( ! is_array( $design ) || ! is_string( $design['name'] ?? null ) || ! is_string( $design['image'] ?? null )
                    || ! ctype_digit( $design['image'] ) || ! in_array( $design['side'] ?? '', array( 'left', 'right' ), true )
                    || ! in_array( $design['style'] ?? '', array( 'normaal', 'kerst' ), true ) ) {
                    throw new RuntimeException( 'De vormgevingen in deze back-up zijn ongeldig.' );
                }
            }
            continue;
        }
        if ( $key === 'intraflow_promotion_destinations' ) {
            if ( ! is_array( $options[ $key ] ) ) {
                throw new RuntimeException( 'De bestemmingen in deze back-up zijn ongeldig.' );
            }
            foreach ( $options[ $key ] as $destination ) {
                if ( ! is_array( $destination ) || ! is_string( $destination['label'] ?? null ) || ! is_string( $destination['url'] ?? null )
                    || ! in_array( wp_parse_url( $destination['url'], PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || ! wp_parse_url( $destination['url'], PHP_URL_HOST ) ) {
                    throw new RuntimeException( 'De bestemmingen in deze back-up zijn ongeldig.' );
                }
            }
            continue;
        }
        if ( is_array( $default ) && ( ! is_array( $options[ $key ] ) || count( $options[ $key ] ) !== count( array_filter( $options[ $key ], 'is_string' ) ) ) ) {
            throw new RuntimeException( 'De instellingen in deze back-up zijn ongeldig.' );
        }
    }
    foreach ( $snapshot['statistics'] as $row ) {
        if ( ! is_array( $row ) || ! is_string( $row['day'] ?? null ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $row['day'] )
            || ! is_string( $row['campaign'] ?? null ) || ! preg_match( '/^[a-z0-9-]{0,64}$/D', $row['campaign'] )
            || ! is_string( $row['event'] ?? null ) || ! preg_match( '/^(bezoek|download|intraflow)(@([01][0-9]|2[0-3]))?$/D', $row['event'] )
            || ! is_scalar( $row['total'] ?? null ) || ! ctype_digit( (string) $row['total'] ) ) {
            throw new RuntimeException( 'De statistieken in deze back-up zijn ongeldig.' );
        }
    }
    $table = $wpdb->prefix . 'intraflow_promotion_counts';
    foreach ( array( $table, $wpdb->options ) as $name ) {
        $status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $name ) ) );
        if ( ( $status->Engine ?? '' ) !== 'InnoDB' ) {
            throw new RuntimeException( 'De database ondersteunt geen veilige hersteltransactie voor deze tabellen.' );
        }
    }
    intraflow_promotion_backup_create();
    if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
        throw new RuntimeException( 'De hersteltransactie kon niet worden gestart.' );
    }
    try {
        if ( $wpdb->query( "DELETE FROM $table" ) === false ) {
            throw new RuntimeException( 'De statistieken konden niet worden vervangen.' );
        }
        foreach ( array_chunk( $snapshot['statistics'], 250 ) as $batch ) {
            $values = array();
            foreach ( $batch as $row ) {
                $values[] = $wpdb->prepare( '(%s,%s,%s,%s)', $row['day'], $row['campaign'], $row['event'], (string) $row['total'] );
            }
            if ( $wpdb->query( "INSERT INTO $table (day,campaign,event,total) VALUES " . implode( ',', $values ) ) === false ) {
                throw new RuntimeException( 'De statistieken konden niet worden teruggezet.' );
            }
        }
        foreach ( $options as $key => $value ) {
            $result = $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no') ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)",
                $key, maybe_serialize( $value )
            ) );
            if ( $result === false ) {
                throw new RuntimeException( 'De instellingen konden niet worden teruggezet.' );
            }
        }
        if ( $wpdb->query( 'COMMIT' ) === false ) {
            throw new RuntimeException( 'Het herstel kon niet worden opgeslagen.' );
        }
    } catch ( Throwable $error ) {
        $wpdb->query( 'ROLLBACK' );
        throw $error;
    }
    foreach ( array_merge( array_keys( $options ), array( 'alloptions', 'notoptions' ) ) as $key ) {
        wp_cache_delete( $key, 'options' );
    }
    do_action( 'wpfc_clear_all_cache', true );
}

add_action( 'admin_post_intraflow_promotion_backup', static function () {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Onvoldoende bevoegdheden.', '', 403 );
    }
    check_admin_referer( 'intraflow_promotion_backup' );
    $redirect = admin_url( 'admin.php?page=intraflow-promoties&onderdeel=backup#ip-backup' );
    try {
        $operation = $_POST['bewerking'] ?? '';
        if ( in_array( $operation, array( 'maken', 'herstellen' ), true ) && ! class_exists( 'ZipArchive' ) ) {
            throw new RuntimeException( 'De PHP ZIP-extensie is niet beschikbaar.' );
        }
        $file = isset( $_POST['bestand'] ) && is_string( $_POST['bestand'] ) ? wp_unslash( $_POST['bestand'] ) : '';
        $path = intraflow_promotion_backup_files()[ $file ] ?? '';
        if ( $operation === 'maken' ) {
            intraflow_promotion_backup_create();
            $message = 'Back-up gemaakt.';
        } elseif ( $operation === 'herstellen' && $path && ( $_POST['bevestigen'] ?? '' ) === '1' ) {
            intraflow_promotion_backup_restore( $path );
            $message = 'Instellingen en statistieken teruggezet.';
        } elseif ( $operation === 'verwijderen' && $path && ( $_POST['bevestigen'] ?? '' ) === '1' ) {
            if ( ! wp_delete_file( $path ) ) {
                throw new RuntimeException( 'Het back-upbestand kon niet worden verwijderd.' );
            }
            $message = 'Back-up verwijderd.';
        } else {
            throw new RuntimeException( 'Kies een beschikbare back-up en bevestig de actie.' );
        }
        $notice = array( 'success', $message );
    } catch ( RuntimeException $error ) {
        $notice = array( 'error', $error->getMessage() );
    }
    set_transient( 'intraflow_promotion_backup_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
    wp_safe_redirect( $redirect );
    exit;
} );

function intraflow_promotion_backup_panel() {
    $open = ( $_GET['onderdeel'] ?? '' ) === 'backup';
    $notice_key = 'intraflow_promotion_backup_notice_' . get_current_user_id();
    $notice = $open ? get_transient( $notice_key ) : false;
    if ( $notice ) {
        delete_transient( $notice_key );
    }
    $files = intraflow_promotion_backup_files();
    ?>
    <details class="ip-admin-panel" id="ip-backup"<?php echo $open ? ' open' : ''; ?>>
      <summary><span class="dashicons dashicons-backup" aria-hidden="true"></span>Back-up en herstel</summary>
      <div class="ip-admin-panel-body">
        <?php if ( $notice ) : ?><div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> inline"><p><?php echo esc_html( $notice[1] ); ?></p></div><?php endif; ?>
        <p>Een back-up bevat alle Promoties-instellingen, promotielinks en historische statistieken van deze website.</p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'intraflow_promotion_backup' ); ?>
          <input type="hidden" name="action" value="intraflow_promotion_backup">
          <button type="submit" class="button button-primary" name="bewerking" value="maken">Back-up maken</button>
        </form>
        <h3>Beschikbare back-ups</h3>
        <?php if ( ! $files ) : ?><p>Er zijn nog geen Promoties-back-ups.</p>
        <?php else : ?>
          <div class="ip-backup-table-wrap" role="region" aria-label="Beschikbare back-ups" tabindex="0">
            <table class="widefat ip-backup-table">
              <thead><tr><th scope="col">Datum</th><th scope="col">Bestandsnaam</th><th scope="col">Grootte</th><th scope="col">Acties</th></tr></thead>
              <tbody>
              <?php foreach ( $files as $name => $path ) : ?>
                <tr>
                  <td><?php echo esc_html( wp_date( 'd-m-Y H:i:s', filemtime( $path ) ) ); ?></td>
                  <th scope="row"><?php echo esc_html( $name ); ?></th>
                  <td><?php echo esc_html( size_format( filesize( $path ), 1 ) ); ?></td>
                  <td>
                    <form class="ip-backup-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                      <?php wp_nonce_field( 'intraflow_promotion_backup', '_wpnonce', false ); ?>
                      <input type="hidden" name="action" value="intraflow_promotion_backup">
                      <input type="hidden" name="bestand" value="<?php echo esc_attr( $name ); ?>">
                      <input type="hidden" name="bevestigen" value="">
                      <button type="submit" class="button" name="bewerking" value="herstellen">Terugzetten</button>
                      <button type="submit" class="button ip-backup-delete" name="bewerking" value="verwijderen">Verwijderen</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </details>
    <?php
}

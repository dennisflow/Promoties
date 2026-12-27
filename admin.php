<?php
defined( 'ABSPATH' ) || exit;
require __DIR__ . '/statistics.php';
require __DIR__ . '/backup.php';

add_action( 'admin_menu', static function () {
    add_menu_page( 'Promoties', 'Promoties', 'manage_options', 'intraflow-promoties', 'intraflow_promotion_admin', 'dashicons-megaphone' );
} );

add_action( 'template_redirect', static function () {
    $page = (int) get_option( 'intraflow_promotion_page', 0 );
    $key = isset( $_GET['promotie_voorbeeld'] ) && is_string( $_GET['promotie_voorbeeld'] ) ? sanitize_key( wp_unslash( $_GET['promotie_voorbeeld'] ) ) : '';
    if ( ! $page || ! is_page( $page ) || ! current_user_can( 'manage_options' ) || ( $_GET['promotie_kader'] ?? '' ) !== '1'
        || ! isset( intraflow_promotion_designs()[ $key ] ) ) {
        return;
    }
    nocache_headers();
    show_admin_bar( false );
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
    <body class="ip-design-frame"><?php echo do_shortcode( '[promotie id="wachtwoordentool"]' ); ?><?php wp_footer(); ?></body>
    </html>
    <?php
    exit;
}, 1 );

add_action( 'admin_enqueue_scripts', static function ( $screen ) {
    if ( $screen === 'toplevel_page_intraflow-promoties' ) {
        wp_enqueue_style( 'intraflow-promoties-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), '1.8.0' );
        wp_enqueue_script( 'intraflow-promoties-backup', plugins_url( 'assets/backup.js', __FILE__ ), array(), '1.6.0', true );
        wp_enqueue_media();
        wp_enqueue_script( 'intraflow-promoties-designs', plugins_url( 'assets/designs.js', __FILE__ ), array( 'media-editor' ), '1.8.2', true );
    }
} );

add_action( 'admin_post_intraflow_promotion_save', static function () {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Onvoldoende bevoegdheden.', '', 403 );
    }
    check_admin_referer( 'intraflow_promotion_save' );
    $intent = isset( $_POST['intent'] ) && is_string( $_POST['intent'] ) ? sanitize_key( wp_unslash( $_POST['intent'] ) ) : '';
    if ( in_array( $intent, array( 'theme', 'design_add', 'design_save', 'design_remove' ), true ) ) {
        intraflow_promotion_save_design( $intent );
    } elseif ( $intent === 'text' ) {
        $submitted = isset( $_POST['text'] ) && is_array( $_POST['text'] ) ? wp_unslash( $_POST['text'] ) : array();
        $text = intraflow_promotion_text();
        foreach ( intraflow_promotion_text_fields() as $key => $field ) {
            if ( ! is_string( $submitted[ $key ] ?? null ) ) {
                continue;
            }
            $value = empty( $field[2] ) ? sanitize_text_field( $submitted[ $key ] ) : sanitize_textarea_field( $submitted[ $key ] );
            if ( ! empty( $field[3] ) ) {
                $value = esc_url_raw( $value, array( 'http', 'https' ) );
                if ( ! wp_parse_url( $value, PHP_URL_HOST ) ) {
                    $value = '';
                }
            }
            if ( $value !== '' ) {
                $text[ $key ] = $value;
            }
        }
        if ( isset( $_FILES['promotion_zip'] ) && UPLOAD_ERR_NO_FILE !== ( $_FILES['promotion_zip']['error'] ?? null ) ) {
            $upload = intraflow_promotion_replace_download( $_FILES['promotion_zip'] );
            if ( is_wp_error( $upload ) ) {
                wp_die( esc_html( $upload->get_error_message() ), 'ZIP kon niet worden vervangen', array( 'back_link' => true ) );
            }
            $text['download_url'] = intraflow_promotion_managed_download_url();
        }
        update_option( 'intraflow_promotion_text', $text, false );
    } elseif ( $intent === 'destination' ) {
        $label = isset( $_POST['destination_name'] ) && is_string( $_POST['destination_name'] ) ? sanitize_text_field( wp_unslash( $_POST['destination_name'] ) ) : '';
        $target = isset( $_POST['destination_url'] ) && is_string( $_POST['destination_url'] ) ? esc_url_raw( wp_unslash( $_POST['destination_url'] ), array( 'http', 'https' ) ) : '';
        if ( $label === '' || ! wp_parse_url( $target, PHP_URL_HOST ) || ! in_array( wp_parse_url( $target, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || wp_parse_url( $target, PHP_URL_USER ) !== null ) {
            wp_die( 'Vul een naam en een geldige HTTP- of HTTPS-URL in.', '', array( 'back_link' => true ) );
        }
        $destinations = intraflow_promotion_destinations();
        $key = str_replace( '-', '', wp_generate_uuid4() );
        $destinations[ $key ] = array( 'label' => $label, 'url' => $target );
        update_option( 'intraflow_promotion_destinations', $destinations, false );
    } elseif ( $intent === 'destination_remove' ) {
        $key = isset( $_POST['destination'] ) && is_string( $_POST['destination'] ) ? sanitize_key( wp_unslash( $_POST['destination'] ) ) : '';
        $destinations = intraflow_promotion_destinations();
        if ( isset( $destinations[ $key ] ) ) {
            $destinations[ $key ]['removed'] = true;
            update_option( 'intraflow_promotion_destinations', $destinations, false );
        }
    } elseif ( $intent === 'campaign' ) {
        $name = isset( $_POST['campaign'] ) && is_string( $_POST['campaign'] ) ? sanitize_text_field( wp_unslash( $_POST['campaign'] ) ) : '';
        $slug = substr( sanitize_title( $name, '', 'save' ), 0, 64 );
        $slug = trim( preg_replace( '/[^a-z0-9-]/', '', $slug ), '-' );
        $campaigns = intraflow_promotion_campaigns();
        $destination = isset( $_POST['destination'] ) && is_string( $_POST['destination'] ) ? sanitize_key( wp_unslash( $_POST['destination'] ) ) : '';
        $target = intraflow_promotion_destinations()[ $destination ] ?? null;
        if ( $destination !== '' && ( ! $target || ! empty( $target['removed'] ) ) ) {
            wp_die( 'Kies een beschikbare bestemming.', '', array( 'back_link' => true ) );
        }
        $retired = (array) get_option( 'intraflow_promotion_retired', array() );
        if ( $slug !== '' && isset( $retired[ $slug ] ) ) {
            $slug = substr( $slug, 0, 55 ) . '-' . strtolower( wp_generate_password( 8, false ) );
        }
        if ( $slug !== '' && ! isset( $campaigns[ $slug ] ) ) {
            if ( $destination !== '' ) {
                $assigned = (array) get_option( 'intraflow_promotion_campaign_destinations', array() );
                $assigned[ $slug ] = $destination;
                update_option( 'intraflow_promotion_campaign_destinations', $assigned, false );
            }
            $campaigns[ $slug ] = $name;
            update_option( 'intraflow_promotion_campaigns', $campaigns, false );
        }
    } elseif ( $intent === 'purge' ) {
        $slug = isset( $_POST['slug'] ) && is_string( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
        $archived = intraflow_promotion_archived();
        if ( isset( $archived[ $slug ] ) && ( $_POST['purge_confirmed'] ?? '' ) === '1' ) {
            global $wpdb;
            if ( $wpdb->delete( $wpdb->prefix . 'intraflow_promotion_counts', array( 'campaign' => $slug ), array( '%s' ) ) === false ) {
                wp_die( 'De statistieken konden niet worden verwijderd.', '', array( 'back_link' => true ) );
            }
            $campaigns = intraflow_promotion_campaigns();
            $assigned = (array) get_option( 'intraflow_promotion_campaign_destinations', array() );
            $retired = (array) get_option( 'intraflow_promotion_retired', array() );
            $retired[ $slug ] = '1';
            update_option( 'intraflow_promotion_retired', $retired, false );
            unset( $campaigns[ $slug ], $assigned[ $slug ], $archived[ $slug ] );
            update_option( 'intraflow_promotion_campaigns', $campaigns, false );
            update_option( 'intraflow_promotion_campaign_destinations', $assigned, false );
            update_option( 'intraflow_promotion_archived', $archived, false );
        }
    } elseif ( in_array( $intent, array( 'archive', 'restore' ), true ) ) {
        $slug = isset( $_POST['slug'] ) && is_string( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
        $active = intraflow_promotion_campaigns();
        $archived = intraflow_promotion_archived();
        if ( $intent === 'archive' && isset( $active[ $slug ] ) ) {
            $archived[ $slug ] = $active[ $slug ];
        } elseif ( $intent === 'restore' ) {
            unset( $archived[ $slug ] );
        }
        update_option( 'intraflow_promotion_archived', $archived, false );
    } elseif ( $intent === 'page' && ! intraflow_promotion_page_url() ) {
        $existing = get_page_by_path( 'wachtwoordentool' );
        if ( $existing ) {
            if ( trim( $existing->post_content ) !== '[promotie id="wachtwoordentool"]' || $existing->post_status !== 'publish' ) {
                wp_die( 'Het adres /wachtwoordentool/ is al in gebruik. Koppel de shortcode via de pagina-editor.' );
            }
            $id = $existing->ID;
        } else {
            $id = wp_insert_post( array(
                'post_type' => 'page',
                'post_status' => 'publish',
                'post_title' => 'Wachtwoordentool',
                'post_name' => 'wachtwoordentool',
                'post_content' => '[promotie id="wachtwoordentool"]',
            ), true );
        }
        if ( is_wp_error( $id ) ) {
            wp_die( esc_html( $id->get_error_message() ) );
        }
        update_option( 'intraflow_promotion_page', (int) $id, false );
    }
    do_action( 'wpfc_clear_all_cache', true );
    $redirect = admin_url( 'admin.php?page=intraflow-promoties' );
    $sections = array( 'theme' => 'vormgeving', 'text' => 'teksten', 'destination' => 'statistieken', 'destination_remove' => 'statistieken', 'campaign' => 'statistieken', 'archive' => 'statistieken', 'restore' => 'statistieken', 'purge' => 'statistieken' );
    $sections += array_fill_keys( array( 'design_add', 'design_save', 'design_remove' ), 'vormgeving' );
    if ( isset( $sections[ $intent ] ) ) {
        $redirect = add_query_arg( 'onderdeel', $sections[ $intent ], $redirect ) . '#ip-' . $sections[ $intent ];
    }
    if ( in_array( $intent, array( 'destination', 'destination_remove' ), true ) ) {
        $redirect = add_query_arg( 'bestemmingen', '1', $redirect );
    }
    wp_safe_redirect( $redirect );
    exit;
} );

function intraflow_promotion_admin() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $campaigns = intraflow_promotion_campaigns();
    $url = intraflow_promotion_page_url();
    $text = intraflow_promotion_text();
    $destinations = array_filter( intraflow_promotion_destinations(), static function ( $destination ) {
        return empty( $destination['removed'] );
    } );
    $section = isset( $_GET['onderdeel'] ) && is_string( $_GET['onderdeel'] ) ? sanitize_key( wp_unslash( $_GET['onderdeel'] ) ) : '';
    ?>
    <div class="wrap ip-admin">
      <h1>Promoties</h1>
      <p>Wachtwoordentool · plaats deze promotie met <code>[promotie id="wachtwoordentool"]</code>.</p>
      <?php if ( ! $url ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'intraflow_promotion_save' ); ?><input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="page">
          <?php submit_button( 'Publiceer de shortcodepagina' ); ?>
        </form>
      <?php else : ?>
        <p><a href="<?php echo esc_url( $url ); ?>">Open de promotiepagina</a>
          <?php foreach ( intraflow_promotion_designs() as $key => $design ) : ?>
            · <a href="<?php echo esc_url( add_query_arg( 'promotie_voorbeeld', $key, $url ) ); ?>"><?php echo esc_html( 'Bekijk ' . $design['name'] ); ?></a>
          <?php endforeach; ?>
        </p>
      <?php endif; ?>
      <details class="ip-admin-panel" id="ip-vormgeving"<?php echo $section === 'vormgeving' ? ' open' : ''; ?>>
      <summary><span class="dashicons dashicons-admin-appearance" aria-hidden="true"></span>Vormgeving</summary>
      <div class="ip-admin-panel-body">
      <?php intraflow_promotion_design_panel( $url ); ?>
      </div>
      </details>
      <details class="ip-admin-panel" id="ip-teksten"<?php echo $section === 'teksten' ? ' open' : ''; ?>>
      <summary><span class="dashicons dashicons-edit" aria-hidden="true"></span>Teksten voor beide ontwerpen</summary>
      <div class="ip-admin-panel-body" id="ip-text">
      <p>De normale editie en de kersteditie gebruiken dezelfde teksten.</p>
      <?php if ( $section === 'teksten' ) : ?>
        <div class="notice notice-success inline"><p>Teksten opgeslagen.</p></div>
      <?php endif; ?>
      <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'intraflow_promotion_save' ); ?><input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="text">
        <table class="form-table"><tbody>
        <?php foreach ( intraflow_promotion_text_fields() as $key => $field ) : ?>
          <tr>
            <th scope="row"><label for="ip-text-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
            <td>
              <?php if ( empty( $field[2] ) ) : ?>
                <input class="regular-text" type="<?php echo empty( $field[3] ) ? 'text' : 'url'; ?>" id="ip-text-<?php echo esc_attr( $key ); ?>" name="text[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $text[ $key ] ); ?>" required>
                <?php if ( $key === 'download_url' ) : ?>
                  <p><strong>Actief ZIP-bestand</strong> <?php echo esc_html( intraflow_promotion_download_filename( $text[ $key ] ) ?: 'Bestandsnaam niet zichtbaar in de URL' ); ?></p>
                  <p><label for="ip-download-file">Nieuwe ZIP uploaden</label><br>
                    <input type="file" id="ip-download-file" name="promotion_zip" accept=".zip,application/zip" aria-describedby="ip-download-file-status"></p>
                  <p class="description" id="ip-download-file-status">Bij ‘Teksten opslaan’ vervangt deze ZIP het vorige bestand dat via Promoties is geüpload. De upload krijgt een vaste downloadlink.</p>
                <?php endif; ?>
              <?php else : ?>
                <textarea class="large-text" rows="2" id="ip-text-<?php echo esc_attr( $key ); ?>" name="text[<?php echo esc_attr( $key ); ?>]" required><?php echo esc_textarea( $text[ $key ] ); ?></textarea>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php submit_button( 'Teksten opslaan' ); ?>
      </form>
      </div>
      </details>
      <details class="ip-admin-panel" id="ip-statistieken"<?php echo $section === 'statistieken' ? ' open' : ''; ?>>
      <summary><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>Statistieken en promotielinks</summary>
      <div class="ip-admin-panel-body">
      <h3>Promotielinks</h3>
      <details class="ip-admin-panel"<?php echo ( $_GET['bestemmingen'] ?? '' ) === '1' ? ' open' : ''; ?>>
      <summary><span class="dashicons dashicons-admin-links" aria-hidden="true"></span>Bestemmingen beheren</summary>
      <div class="ip-admin-panel-body">
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'intraflow_promotion_save' ); ?><input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="destination">
        <label>Naam van bestemming <input name="destination_name" maxlength="64" required></label>
        <label>Bestemmings-URL <input type="url" name="destination_url" class="regular-text" required placeholder="https://"></label>
        <?php submit_button( 'Bestemming toevoegen', 'secondary' ); ?>
      </form>
      <?php if ( $destinations ) : ?>
        <div class="ip-backup-table-wrap" role="region" aria-label="Bestemmingen" tabindex="0">
          <table class="widefat ip-backup-table">
            <thead><tr><th scope="col">Naam</th><th scope="col">Bestemmings-URL</th><th scope="col">Acties</th></tr></thead>
            <tbody>
              <?php foreach ( $destinations as $key => $destination ) : ?>
                <tr>
                  <th scope="row"><?php echo esc_html( $destination['label'] ); ?></th>
                  <td><?php echo esc_html( $destination['url'] ); ?></td>
                  <td>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                      <?php wp_nonce_field( 'intraflow_promotion_save' ); ?>
                      <input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="destination_remove">
                      <input type="hidden" name="destination" value="<?php echo esc_attr( $key ); ?>">
                      <button class="button ip-backup-delete" aria-label="<?php echo esc_attr( 'Verwijder bestemming ' . $destination['label'] ); ?>">Verwijderen</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else : ?><p>Er zijn nog geen extra bestemmingen.</p><?php endif; ?>
      </div>
      </details>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'intraflow_promotion_save' ); ?><input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="campaign">
        <label for="ip-campaign">Naam van de promotie</label> <input id="ip-campaign" name="campaign" maxlength="64" required placeholder="Bijv. LinkedIn december">
        <label>Bestemming <select name="destination">
          <option value="">Wachtwoordentool (promotiepagina)</option>
          <?php foreach ( $destinations as $key => $destination ) : ?>
            <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $destination['label'] . ' · ' . $destination['url'] ); ?></option>
          <?php endforeach; ?>
        </select></label>
        <p>Voor andere bestemmingen meet Promoties hoe vaak de deelbare link wordt geopend.</p>
        <?php submit_button( 'Promotielink aanmaken' ); ?>
      </form>
      <h3>Statistieken</h3>
      <p>Bezoeken zijn gemeten paginaweergaven, zonder cookies of bezoekersprofielen. Een downloadklik bevestigt dat de knop is gebruikt.</p>
      <?php intraflow_promotion_statistics( $campaigns, $url, $text ); ?>
      </div>
      </details>
      <?php intraflow_promotion_backup_panel(); ?>
    </div>
    <?php
}

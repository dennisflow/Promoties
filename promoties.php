<?php
/**
 * Plugin Name: Promoties
 * Description: Promotiepagina's, vormgeving, deelbare links en geaggregeerde statistieken.
 * Version: 1.9.0
 * Requires PHP: 7.4
 * Author: Intraflow
 */
defined( 'ABSPATH' ) || exit;

require __DIR__ . '/text.php';
require __DIR__ . '/designs.php';
require __DIR__ . '/download.php';

register_activation_hook( __FILE__, static function () {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'intraflow_promotion_counts';
    dbDelta( "CREATE TABLE $table (
        day date NOT NULL,
        campaign varchar(64) NOT NULL,
        event varchar(32) NOT NULL,
        total bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (day,campaign,event)
    ) " . $wpdb->get_charset_collate() . ';' );
} );

function intraflow_promotion_page_url() {
    $page = (int) get_option( 'intraflow_promotion_page', 0 );
    return $page && get_post_status( $page ) === 'publish' ? get_permalink( $page ) : '';
}

function intraflow_promotion_campaigns() {
    return (array) get_option( 'intraflow_promotion_campaigns', array() );
}

function intraflow_promotion_archived() {
    return (array) get_option( 'intraflow_promotion_archived', array() );
}

function intraflow_promotion_destinations() {
    return (array) get_option( 'intraflow_promotion_destinations', array() );
}

function intraflow_promotion_campaign_destination( $slug ) {
    $assigned = (array) get_option( 'intraflow_promotion_campaign_destinations', array() );
    return intraflow_promotion_destinations()[ $assigned[ $slug ] ?? '' ]['url'] ?? '';
}

function intraflow_promotion_record_event( $campaign, $event ) {
    global $wpdb;
    $table = $wpdb->prefix . 'intraflow_promotion_counts';
    $now = current_datetime();
    $day = $now->format( 'Y-m-d' );
    return $wpdb->query( $wpdb->prepare(
        "INSERT INTO $table (day,campaign,event,total) VALUES (%s,%s,%s,1),(%s,%s,%s,1) ON DUPLICATE KEY UPDATE total=total+1",
        $day, $campaign, $event,
        $day, $campaign, $event . '@' . $now->format( 'H' )
    ) );
}

add_action( 'template_redirect', static function () {
    if ( ! isset( $_GET['intraflow_promo'] ) || ! is_string( $_GET['intraflow_promo'] ) ) {
        return;
    }
    $slug = sanitize_key( wp_unslash( $_GET['intraflow_promo'] ) );
    $target = intraflow_promotion_campaign_destination( $slug );
    nocache_headers();
    if ( ! $target || ! isset( intraflow_promotion_campaigns()[ $slug ] ) || isset( intraflow_promotion_archived()[ $slug ] ) ) {
        wp_die( 'Deze promotielink is niet beschikbaar.', '', array( 'response' => 404 ) );
    }
    if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'GET' ) {
        intraflow_promotion_record_event( $slug, 'bezoek' );
    }
    // Targets are saved by an administrator and limited to absolute HTTP(S) URLs.
    wp_redirect( $target, 302, 'Intraflow Promoties' );
    exit;
}, 0 );

add_action( 'rest_api_init', static function () {
    register_rest_route( 'promoties/v1', '/event', array(
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => static function ( WP_REST_Request $request ) {
            if ( $request->get_header( 'sec_fetch_site' ) === 'cross-site' || ! intraflow_promotion_page_url() ) {
                return new WP_Error( 'promotion_forbidden', 'Verzoek geweigerd.', array( 'status' => 403 ) );
            }
            $event = $request->get_param( 'event' );
            $campaign = $request->get_param( 'campaign' );
            if ( ! in_array( $event, array( 'bezoek', 'download', 'intraflow' ), true ) || ! is_string( $campaign ) || strlen( $campaign ) > 64 ) {
                return new WP_Error( 'promotion_invalid', 'Ongeldige meting.', array( 'status' => 400 ) );
            }
            if ( ! isset( intraflow_promotion_campaigns()[ $campaign ] ) || isset( intraflow_promotion_archived()[ $campaign ] )
                || intraflow_promotion_campaign_destination( $campaign ) ) {
                $campaign = '';
            }
            $saved = intraflow_promotion_record_event( $campaign, $event );
            return new WP_REST_Response( null, $saved === false ? 503 : 204 );
        },
    ) );
} );

function intraflow_promotion_assets() {
    wp_enqueue_style( 'intraflow-promoties', plugins_url( 'assets/promoties.css', __FILE__ ), array(), '1.8.0' );
    wp_enqueue_script( 'intraflow-promoties', plugins_url( 'assets/promoties.js', __FILE__ ), array(), '1.0.0', true );
}

add_shortcode( 'promotie', static function ( $atts ) {
    $atts = shortcode_atts( array( 'id' => 'wachtwoordentool' ), $atts );
    if ( $atts['id'] !== 'wachtwoordentool' ) {
        return '';
    }
    intraflow_promotion_assets();
    $preview = current_user_can( 'manage_options' ) && isset( $_GET['promotie_voorbeeld'] ) && is_string( $_GET['promotie_voorbeeld'] )
        ? sanitize_key( wp_unslash( $_GET['promotie_voorbeeld'] ) ) : '';
    $designs = intraflow_promotion_designs();
    $is_preview = isset( $designs[ $preview ] );
    $design = $designs[ $is_preview ? $preview : intraflow_promotion_active_design( $designs ) ];
    if ( $is_preview && ( $_GET['promotie_kader'] ?? '' ) === '1' && ( $_GET['promotie_concept'] ?? '' ) === '1' ) {
        $design['side'] = ( $_GET['concept_kant'] ?? '' ) === 'right' ? 'right' : 'left';
        $design['style'] = ( $_GET['concept_stijl'] ?? '' ) === 'kerst' ? 'kerst' : 'normaal';
        $attachment = isset( $_GET['concept_beeld'] ) && is_string( $_GET['concept_beeld'] ) ? absint( $_GET['concept_beeld'] ) : 0;
        $design['image'] = $attachment && wp_attachment_is_image( $attachment ) ? (string) $attachment : '0';
    }
    $christmas = $design['style'] === 'kerst';
    $image = $design['image'] ? wp_get_attachment_image( (int) $design['image'], 'large' ) : '';
    $text = intraflow_promotion_text();
    ob_start();
    ?>
    <div class="ip-promotion <?php echo $christmas ? 'ip-christmas' : 'ip-normal'; ?> <?php echo $design['side'] === 'right' ? 'ip-copy-right' : 'ip-copy-left'; ?>" data-promotion-endpoint="<?php echo esc_url( $is_preview ? '' : rest_url( 'promoties/v1/event' ) ); ?>">
      <section class="ip-opening">
        <div class="ip-copy">
          <p class="ip-kicker"><?php echo esc_html( $text['kicker'] ); ?></p>
          <h1><?php echo esc_html( $text['title'] ); ?></h1>
          <p><?php echo nl2br( esc_html( $text['intro'] ), false ); ?></p>
          <a class="ip-download" data-promotion-click="download" href="<?php echo esc_url( $text['download_url'], array( 'http', 'https' ) ); ?>"<?php echo $text['download_url'] !== intraflow_promotion_managed_download_url() ? ' download' : ''; ?>><?php echo esc_html( $text['download'] ); ?></a>
          <small><?php echo esc_html( $text['note'] ); ?></small>
        </div>
        <?php if ( $image ) : ?>
            <div class="ip-visual ip-custom-visual"><?php echo $image; ?></div>
        <?php elseif ( $christmas ) : ?>
            <div class="ip-visual ip-bauble" aria-hidden="true"><span>••••</span></div>
        <?php else : ?>
            <div class="ip-visual ip-illustration" aria-hidden="true">
              <img src="<?php echo esc_url( plugins_url( 'assets/illustratie.svg', __FILE__ ) ); ?>" alt="" width="300" height="180">
            </div>
        <?php endif; ?>
      </section>
      <div class="ip-bottom ip-trial"><a href="<?php echo esc_url( $text['trial_url'], array( 'http', 'https' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $text['trial_label'] ); ?></a></div>
      <section class="ip-details" aria-label="<?php echo esc_attr( $text['section'] ); ?>">
        <?php foreach ( array( 1, 2, 3 ) as $index ) : ?>
          <div><h2><?php echo esc_html( $text[ 'title_' . $index ] ); ?></h2><p><?php echo nl2br( esc_html( $text[ 'body_' . $index ] ), false ); ?></p></div>
        <?php endforeach; ?>
      </section>
      <div class="ip-bottom"><a data-promotion-click="intraflow" href="<?php echo esc_url( home_url( '/over-intraflow/' ) ); ?>"><?php echo esc_html( $text['intraflow'] ); ?></a></div>
    </div>
    <?php
    return ob_get_clean();
} );

add_filter( 'template_include', static function ( $template ) {
    $page = (int) get_option( 'intraflow_promotion_page', 0 );
    return $page && is_page( $page ) && shortcode_exists( 'intraflow_frame' ) ? __DIR__ . '/page.php' : $template;
}, 1000 );

add_filter( 'body_class', static function ( $classes ) {
    if ( is_page( (int) get_option( 'intraflow_promotion_page', 0 ) ) && get_option( 'intraflow_promotion_page' ) && shortcode_exists( 'intraflow_frame' ) ) {
        $classes[] = 'intraflow-build';
    }
    return $classes;
} );

add_action( 'wp_enqueue_scripts', static function () {
    $page = (int) get_option( 'intraflow_promotion_page', 0 );
    if ( $page && is_page( $page ) && function_exists( 'intraflow_site_enqueue' ) ) {
        intraflow_site_enqueue();
        intraflow_promotion_assets();
    }
}, 27 );

add_filter( 'do_shortcode_tag', static function ( $html, $tag, $atts ) {
    if ( $tag !== 'intraflow_frame' || ( $atts['slot'] ?? '' ) !== 'header' ) {
        return $html;
    }
    $url = intraflow_promotion_page_url();
    if ( ! $url || strpos( $html, '</nav>' ) === false ) {
        return $html;
    }
    if ( strpos( $html, 'href="' . esc_url( $url ) . '"' ) !== false ) {
        return $html;
    }
    $link = '<div class="elementor-element elementor-widget if-button if-button--text"><a class="elementor-button" href="' . esc_url( $url ) . '">Wachtwoordentool</a></div>';
    return str_replace( '</nav>', $link . '</nav>', $html );
}, 10, 3 );

add_action( 'wp_enqueue_scripts', static function () {
    if ( intraflow_promotion_page_url() && wp_style_is( 'intraflow-site', 'enqueued' ) ) {
        wp_add_inline_style( 'intraflow-site', '@media (min-width:1091px) and (max-width:1290px){.intraflow-build .if-nav.e-con{gap:.47rem}.intraflow-build .if-nav .elementor-button{font-size:.77rem}.intraflow-build .if-header.e-con{gap:.6rem;padding-inline:1.35rem}}' );
    }
}, 40 );

require __DIR__ . '/admin.php';

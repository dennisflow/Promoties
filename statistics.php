<?php
defined( 'ABSPATH' ) || exit;

function intraflow_promotion_statistics_period( $period, $today ) {
    $first = $today;
    $buckets = array();
    $day_keys = array();
    if ( $period === 'dag' ) {
        for ( $hour = 0; $hour < 24; ++$hour ) {
            $key = sprintf( '%02d', $hour );
            $buckets[ $key ] = $key . ':00';
        }
        return array( $first, $buckets, $day_keys, 'uurtotalen' );
    }

    if ( $period === 'week' ) {
        $first = $today->modify( '-6 days' );
    } else {
        $months = array( 'maand' => 1, 'kwartaal' => 3, 'jaar' => 12 );
        $month = $today->modify( 'first day of this month' )->modify( '-' . $months[ $period ] . ' months' );
        $first = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'm' ), min( (int) $today->format( 'j' ), (int) $month->format( 't' ) ) );
    }
    $units = array( 'week' => 'dagtotalen', 'maand' => 'weektotalen', 'kwartaal' => 'weektotalen', 'jaar' => 'maandtotalen' );
    foreach ( new DatePeriod( $first, new DateInterval( 'P1D' ), $today->modify( '+1 day' ) ) as $index => $date ) {
        $day = $date->format( 'Y-m-d' );
        if ( $period === 'jaar' ) {
            $bucket = $date->format( 'Y-m' );
            $label = wp_date( 'M y', $date->getTimestamp() );
        } elseif ( $period === 'week' ) {
            $bucket = $day;
            $label = wp_date( 'j M', $date->getTimestamp() );
        } else {
            $bucket = intdiv( $index, 7 );
            $label = wp_date( 'j M', $date->getTimestamp() );
        }
        $buckets[ $bucket ] = $buckets[ $bucket ] ?? $label;
        $day_keys[ $day ] = $bucket;
    }
    return array( $first, $buckets, $day_keys, $units[ $period ] );
}

function intraflow_promotion_statistics( $campaigns, $url, $text ) {
    global $wpdb;
    $archived = intraflow_promotion_archived();
    $periods = array( 'dag' => 'Dag', 'week' => 'Week', 'maand' => 'Maand', 'kwartaal' => 'Kwartaal', 'jaar' => 'Jaar' );
    $period = isset( $_GET['periode'] ) && is_string( $_GET['periode'] ) ? sanitize_key( wp_unslash( $_GET['periode'] ) ) : 'maand';
    $period = array( 7 => 'week', 30 => 'maand', 90 => 'kwartaal' )[ $period ] ?? $period;
    $period = isset( $periods[ $period ] ) ? $period : 'maand';
    $selection = isset( $_GET['grafiek'] ) && is_string( $_GET['grafiek'] ) ? sanitize_key( wp_unslash( $_GET['grafiek'] ) ) : '';
    $choices = array( '' => 'Alle bezoeken', '~direct' => 'Zonder promotielink' );
    foreach ( $campaigns as $slug => $name ) {
        $choices[ 'link-' . $slug ] = isset( $archived[ $slug ] ) ? $name . ' (verwijderd)' : $name;
    }
    if ( ( $_GET['grafiek'] ?? '' ) === '~direct' ) {
        $selection = '~direct';
    }
    $selection = array_key_exists( $selection, $choices ) ? $selection : '';
    $selected_slug = $selection === '~direct' ? '' : substr( $selection, 5 );
    $today = current_datetime()->setTime( 0, 0 );
    list( $first, $buckets, $day_keys, $unit ) = intraflow_promotion_statistics_period( $period, $today );
    $table = $wpdb->prefix . 'intraflow_promotion_counts';
    $event_filter = $period === 'dag' ? '' : " AND event IN ('bezoek','download','intraflow')";
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT day,campaign,event,total FROM $table WHERE day BETWEEN %s AND %s$event_filter",
        $first->format( 'Y-m-d' ), $today->format( 'Y-m-d' )
    ), ARRAY_A );
    $labels = array( 'bezoek' => 'Bezoeken', 'download' => $text['download'], 'intraflow' => $text['intraflow'] );
    $totals = array();
    $timeline = array();
    $grand = array_fill_keys( array_keys( $labels ), 0 );
    foreach ( (array) $rows as $row ) {
        list( $event, $hour ) = array_pad( explode( '@', $row['event'], 2 ), 2, null );
        $slug = $row['campaign'];
        $day = $row['day'];
        $amount = (int) $row['total'];
        if ( ! isset( $labels[ $event ] ) ) {
            continue;
        }
        if ( $hour === null ) {
            $grand[ $event ] += $amount;
            $totals[ $slug ][ $event ] = ( $totals[ $slug ][ $event ] ?? 0 ) + $amount;
        }
        $bucket = $period === 'dag' ? $hour : ( $day_keys[ $day ] ?? null );
        if ( $bucket !== null && ( $selection === '' || $slug === $selected_slug ) ) {
            $timeline[ $bucket ][ $event ] = ( $timeline[ $bucket ][ $event ] ?? 0 ) + $amount;
        }
    }
    $maximum = 1;
    foreach ( $timeline as $values ) {
        $maximum = max( $maximum, max( $values ) );
    }
    ?>
    <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#ip-statistieken' ); ?>" class="ip-stats-filter">
      <input type="hidden" name="page" value="intraflow-promoties"><input type="hidden" name="onderdeel" value="statistieken">
      <label>Periode <select name="periode">
        <?php foreach ( $periods as $days => $label ) : ?>
          <option value="<?php echo esc_attr( $days ); ?>" <?php selected( $period, $days ); ?>><?php echo esc_html( $label ); ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>Grafiek voor <select name="grafiek">
        <?php foreach ( $choices as $key => $label ) : ?>
          <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selection, $key ); ?>><?php echo esc_html( $label ); ?></option>
        <?php endforeach; ?>
      </select></label>
      <button class="button">Filter toepassen</button>
    </form>
    <h4><?php echo esc_html( $choices[ $selection ] . ' · ' . wp_date( 'j M Y', $first->getTimestamp() ) . ( $period === 'dag' ? '' : ' – ' . wp_date( 'j M Y', $today->getTimestamp() ) ) ); ?></h4>
    <?php if ( $period === 'dag' ) : ?><p>De grafiek bevat metingen vanaf de invoering van uurregistratie. De tabel toont het volledige dagtotaal.</p><?php endif; ?>
    <ul class="ip-chart-legend">
      <?php foreach ( $labels as $key => $label ) : ?>
        <li><span class="ip-series-<?php echo esc_attr( $key ); ?>" aria-hidden="true"></span><?php echo esc_html( $label ); ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ( ! $timeline ) : ?><p>Geen metingen voor deze selectie en periode.</p><?php endif; ?>
    <div class="ip-chart-scroll" role="region" aria-label="<?php echo esc_attr( 'Grafiek met ' . $unit . ', horizontaal schuifbaar' ); ?>" tabindex="0">
      <div class="ip-chart">
        <?php foreach ( $buckets as $bucket => $day_label ) :
            $values = $timeline[ $bucket ] ?? array();
            $description = array( $day_label );
        ?>
          <div class="ip-chart-day" tabindex="0">
            <div class="ip-chart-bars" aria-hidden="true">
              <?php foreach ( $labels as $event => $label ) :
                  $amount = $values[ $event ] ?? 0;
                  $description[] = $label . ' ' . number_format_i18n( $amount );
              ?>
                <span class="ip-series-<?php echo esc_attr( $event ); ?>" style="height:<?php echo esc_attr( 100 * $amount / $maximum ); ?>%"></span>
              <?php endforeach; ?>
            </div>
            <span class="ip-chart-date" aria-hidden="true"><?php echo esc_html( $day_label ); ?></span>
            <span class="ip-chart-tip"><?php echo esc_html( implode( ' · ', $description ) ); ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="ip-admin-stats" role="region" aria-label="Statistiekentabel" tabindex="0">
      <table class="widefat striped"><thead><tr><th>Promotie</th><th>Deelbare link</th>
        <?php foreach ( $labels as $label ) : ?><th><?php echo esc_html( $label ); ?></th><?php endforeach; ?><th>Beheer</th></tr></thead><tbody>
      <tr><th scope="row">Totaal</th><td></td><?php foreach ( $grand as $amount ) : ?><td><?php echo esc_html( number_format_i18n( $amount ) ); ?></td><?php endforeach; ?><td></td></tr>
      <?php foreach ( array( '' => 'Zonder promotielink' ) + $campaigns as $slug => $name ) :
          $removed = isset( $archived[ $slug ] );
          $destination = intraflow_promotion_campaign_destination( $slug );
          $share = $destination ? add_query_arg( 'intraflow_promo', $slug, home_url( '/' ) ) : ( $url ? add_query_arg( 'promotie', $slug, $url ) : '' );
      ?>
        <tr><th scope="row"><?php echo esc_html( $name ); ?></th><td>
          <?php if ( $removed ) : ?>Verwijderd
          <?php elseif ( $slug !== '' && $share ) : ?>
            <input readonly class="large-text" aria-label="<?php echo esc_attr( 'Link voor ' . $name ); ?>" value="<?php echo esc_attr( $share ); ?>">
          <?php endif; ?>
          <?php if ( $destination ) : ?><small><?php echo esc_html( $destination ); ?></small><?php endif; ?></td>
          <?php foreach ( $labels as $event => $label ) : ?><td><?php echo esc_html( number_format_i18n( $totals[ $slug ][ $event ] ?? 0 ) ); ?></td><?php endforeach; ?>
          <td><?php if ( $slug !== '' ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
              <?php wp_nonce_field( 'intraflow_promotion_save' ); ?><input type="hidden" name="action" value="intraflow_promotion_save">
              <input type="hidden" name="intent" value="<?php echo $removed ? 'restore' : 'archive'; ?>">
              <input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
              <button class="button" aria-label="<?php echo esc_attr( ( $removed ? 'Herstel ' : 'Verwijder ' ) . $name ); ?>"><?php echo $removed ? 'Herstellen' : 'Verwijderen'; ?></button>
            </form>
            <?php if ( $removed ) : ?>
              <details class="ip-purge">
                <summary>Definitief verwijderen</summary>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                  <?php wp_nonce_field( 'intraflow_promotion_save' ); ?><input type="hidden" name="action" value="intraflow_promotion_save">
                  <input type="hidden" name="intent" value="purge"><input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
                  <p><label><input type="checkbox" name="purge_confirmed" value="1" required> Wis deze link en zijn statistieken definitief.</label></p>
                  <button class="button ip-backup-delete">Definitief verwijderen</button>
                </form>
              </details>
            <?php endif; ?>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
    <?php
}

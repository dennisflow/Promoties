<?php
defined( 'ABSPATH' ) || exit;

function intraflow_promotion_designs() {
    $defaults = array(
        'normaal' => array( 'name' => 'Normaal · Persoonlijk gemaakt', 'side' => 'right', 'image' => '0', 'style' => 'normaal' ),
        'kerst' => array( 'name' => 'Kerst · Gouden kerstbal', 'side' => 'left', 'image' => '0', 'style' => 'kerst' ),
    );
    $saved = get_option( 'intraflow_promotion_designs' );
    return is_array( $saved ) && $saved ? $saved : $defaults;
}

function intraflow_promotion_active_design( $designs ) {
    $key = get_option( 'intraflow_promotion_theme', 'normaal' );
    return isset( $designs[ $key ] ) ? $key : array_key_first( $designs );
}

function intraflow_promotion_save_design( $intent ) {
    $designs = intraflow_promotion_designs();
    $key = isset( $_POST['design'] ) && is_string( $_POST['design'] ) ? sanitize_key( wp_unslash( $_POST['design'] ) ) : '';
    if ( $intent === 'theme' ) {
        if ( isset( $designs[ $key ] ) ) {
            update_option( 'intraflow_promotion_theme', $key, false );
        }
        return;
    }
    if ( $intent === 'design_remove' ) {
        if ( isset( $designs[ $key ] ) && $key !== intraflow_promotion_active_design( $designs ) ) {
            unset( $designs[ $key ] );
        }
    } elseif ( $intent === 'design_add' || isset( $designs[ $key ] ) ) {
        $name = isset( $_POST['design_name'] ) && is_string( $_POST['design_name'] ) ? sanitize_text_field( wp_unslash( $_POST['design_name'] ) ) : '';
        $image = isset( $_POST['image'] ) && is_string( $_POST['image'] ) ? absint( $_POST['image'] ) : 0;
        if ( $name === '' || ( $image && ! wp_attachment_is_image( $image ) ) || ( $intent === 'design_add' && ! $image ) ) {
            wp_die( 'Vul een naam in en kies een geldige afbeelding uit de mediabibliotheek.', '', array( 'back_link' => true ) );
        }
        if ( $intent === 'design_add' ) {
            $key = 'ontwerp-' . wp_generate_uuid4();
        }
        $designs[ $key ] = array(
            'name' => $name,
            'side' => ( $_POST['side'] ?? '' ) === 'right' ? 'right' : 'left',
            'image' => (string) $image,
            'style' => ( $_POST['style'] ?? '' ) === 'kerst' ? 'kerst' : 'normaal',
        );
    }
    update_option( 'intraflow_promotion_designs', $designs, false );
}

function intraflow_promotion_design_editor( $key, $design ) {
    $intent = $key === '' ? 'design_add' : 'design_save';
    ?>
    <form method="post" class="ip-design-editor" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
      <?php wp_nonce_field( 'intraflow_promotion_save' ); ?>
      <input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="<?php echo esc_attr( $intent ); ?>">
      <input type="hidden" name="design" value="<?php echo esc_attr( $key ); ?>">
      <label>Naam <input name="design_name" maxlength="80" required value="<?php echo esc_attr( $design['name'] ); ?>"></label>
      <label>Tekstpositie <select name="side">
        <option value="left" <?php selected( $design['side'], 'left' ); ?>>Links</option>
        <option value="right" <?php selected( $design['side'], 'right' ); ?>>Rechts</option>
      </select></label>
      <label>Stijl <select name="style">
        <option value="normaal" <?php selected( $design['style'], 'normaal' ); ?>>Rood</option>
        <option value="kerst" <?php selected( $design['style'], 'kerst' ); ?>>Groen</option>
      </select></label>
      <input type="hidden" name="image" value="<?php echo esc_attr( $design['image'] ); ?>">
      <span class="ip-design-image-name"><?php echo esc_html( $design['image'] ? get_the_title( (int) $design['image'] ) : 'Standaardillustratie' ); ?></span>
      <button type="button" class="button ip-design-image">Afbeelding kiezen</button>
      <?php if ( $key !== '' ) : ?><button type="button" class="button ip-design-reset">Standaardillustratie</button><?php endif; ?>
      <button class="button button-primary"><?php echo $key === '' ? 'Vormgeving toevoegen' : 'Wijzigingen opslaan'; ?></button>
    </form>
    <?php
}

function intraflow_promotion_design_panel( $url ) {
    $designs = intraflow_promotion_designs();
    $active = intraflow_promotion_active_design( $designs );
    $preview = $url ? add_query_arg( array( 'promotie_voorbeeld' => $active, 'promotie_kader' => '1' ), $url ) : '';
    ?>
    <div class="ip-design-layout">
      <div>
        <form id="ip-design-active" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <?php wp_nonce_field( 'intraflow_promotion_save' ); ?>
          <input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="theme">
        </form>
        <div class="ip-backup-table-wrap" role="region" aria-label="Vormgevingen" tabindex="0">
          <table class="widefat ip-backup-table ip-design-table">
            <thead><tr><th scope="col">Actief</th><th scope="col">Naam</th><th scope="col">Tekstpositie</th><th scope="col">Acties</th></tr></thead>
            <tbody>
              <?php foreach ( $designs as $key => $design ) : ?>
                <tr data-preview="<?php echo esc_url( $url ? add_query_arg( array( 'promotie_voorbeeld' => $key, 'promotie_kader' => '1' ), $url ) : '' ); ?>">
                  <td><input type="radio" name="design" value="<?php echo esc_attr( $key ); ?>" form="ip-design-active" <?php checked( $key, $active ); ?> aria-label="<?php echo esc_attr( 'Toon ' . $design['name'] . ' op de website' ); ?>"></td>
                  <th scope="row"><?php echo esc_html( $design['name'] ); ?></th>
                  <td><?php echo $design['side'] === 'right' ? 'Rechts' : 'Links'; ?></td>
                  <td class="ip-design-actions">
                    <a class="button" href="#ip-edit-<?php echo esc_attr( $key ); ?>">Bewerken</a>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                      <?php wp_nonce_field( 'intraflow_promotion_save' ); ?>
                      <input type="hidden" name="action" value="intraflow_promotion_save"><input type="hidden" name="intent" value="design_remove">
                      <input type="hidden" name="design" value="<?php echo esc_attr( $key ); ?>">
                      <button class="button ip-backup-delete" <?php disabled( $key, $active ); ?>>Verwijderen</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p><button class="button button-primary" form="ip-design-active">Actieve vormgeving opslaan</button></p>
        <p class="description">Een actieve vormgeving kun je verwijderen zodra je een andere hebt ingesteld.</p>
        <?php foreach ( $designs as $key => $design ) : ?>
          <details class="ip-design-fields"><summary>Bewerk <?php echo esc_html( $design['name'] ); ?></summary>
            <div id="ip-edit-<?php echo esc_attr( $key ); ?>"><?php intraflow_promotion_design_editor( $key, $design ); ?></div>
          </details>
        <?php endforeach; ?>
        <details class="ip-design-fields"><summary>Nieuwe vormgeving</summary>
          <?php intraflow_promotion_design_editor( '', array( 'name' => '', 'side' => 'right', 'style' => 'normaal', 'image' => '0' ) ); ?>
        </details>
      </div>
      <div class="ip-design-preview">
        <h3>Voorbeeld<span class="ip-design-preview-name"></span></h3>
        <?php if ( $preview ) : ?>
          <iframe title="Voorbeeld van de vormgeving" src="<?php echo esc_url( $preview ); ?>" data-active-preview="<?php echo esc_url( $preview ); ?>"></iframe>
        <?php else : ?><p>Publiceer eerst de shortcodepagina om een voorbeeld te zien.</p><?php endif; ?>
      </div>
    </div>
    <?php
}

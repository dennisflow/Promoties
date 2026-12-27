<?php
defined( 'ABSPATH' ) || exit;

function intraflow_promotion_text_fields() {
    return array(
        'kicker' => array( 'Bovenregel', 'Gratis Wachtwoordentool' ),
        'title' => array( 'Hoofdtitel', 'Een kleine tool met aandacht voor details.' ),
        'intro' => array( 'Introductie', 'Maak wachtwoorden en wachtzinnen met de gratis Wachtwoordentool van Intraflow. Stel uw eigen voorkeuren in en gebruik de tool in uw eigen omgeving.', true ),
        'download' => array( 'Downloadknop', 'Download gratis' ),
        'download_url' => array( 'Downloadlink – URL', plugins_url( 'assets/Wachtwoordentool-2.28.zip', __FILE__ ), false, true ),
        'note' => array( 'Tekst onder de downloadknop', 'ZIP met installatiehandleiding' ),
        'section' => array( 'Naam van de toelichtingssectie voor schermlezers', 'Over de tool' ),
        'title_1' => array( 'Blok 1 – titel', 'Wachtwoorden' ),
        'body_1' => array( 'Blok 1 – tekst', 'Kies de instellingen die bij uw gebruik passen.', true ),
        'title_2' => array( 'Blok 2 – titel', 'Wachtzinnen' ),
        'body_2' => array( 'Blok 2 – tekst', 'Maak een wachtzin met de ingebouwde generator.', true ),
        'title_3' => array( 'Blok 3 – titel', 'Van Intraflow' ),
        'body_3' => array( 'Blok 3 – tekst', 'Gratis te downloaden en zelf te installeren.', true ),
        'intraflow' => array( 'Link onderaan', 'Meer over Intraflow' ),
        'trial_label' => array( 'Probeerlink – tekst', 'Probeer de Wachtwoordentool!' ),
        'trial_url' => array( 'Probeerlink – URL', 'http://wachtwoord.intraflow.nl', false, true ),
    );
}

function intraflow_promotion_text() {
    $saved = (array) get_option( 'intraflow_promotion_text', array() );
    $text = array();
    foreach ( intraflow_promotion_text_fields() as $key => $field ) {
        $text[ $key ] = is_string( $saved[ $key ] ?? null ) ? $saved[ $key ] : $field[1];
    }
    return $text;
}

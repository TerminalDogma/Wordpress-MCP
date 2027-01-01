<?php
/** Check the shipped name data without installing the optional demo snapshot. */
use MSC\BabyNames;

$entries = BabyNames::research();
$es = json_decode( file_get_contents( WP_CONTENT_DIR . '/themes/msc-screening-room/inc/baby-names-es.json' ), true, 8, JSON_THROW_ON_ERROR );
if ( 5655 !== count( $entries ) ) { throw new RuntimeException( 'Incomplete name reference set.' ); }
$keys = array_unique( array_map( array( BabyNames::class, 'accent_key' ), array_keys( $entries ) ) );
if ( count( $keys ) !== 5579 || 'sofia' !== BabyNames::accent_key( "Sofi\u{0301}a" )
    || 'miguel angel' !== BabyNames::accent_key( 'Miguel Ángel' )
    || BabyNames::accent_key( 'Noé' ) !== BabyNames::accent_key( 'Noe' )
    || BabyNames::accent_key( 'Bjorn' ) !== BabyNames::accent_key( 'Bjørn' )
    || 'bjorn' !== BabyNames::accent_key( 'BJØRN' )
    || BabyNames::accent_key( 'Ægir' ) === BabyNames::accent_key( 'Aegir' )
    || BabyNames::accent_key( "Ry'Lee" ) === BabyNames::accent_key( 'Rylee' ) ) {
    throw new RuntimeException( 'Accented spellings were separated or unrelated spellings were grouped.' );
}
foreach ( $entries as $name => $facts ) {
    $note = BabyNames::history( $name, $facts );
    if ( empty( $facts['origin'] ) || empty( $facts['meaning'] ) || empty( $facts['refs']['meaning'] ) || empty( $facts['refs']['origin'] )
        || empty( $es['meanings'][ $facts['meaning'] ] ) || empty( $note['refs'] ) || empty( $note['en'] ) || empty( $note['es'] )
        || $note['en'] === $note['es'] ) {
        throw new RuntimeException( "Missing facts, translations or citations for $name." );
    }
    foreach ( explode( ', ', $facts['origin'] ) as $origin ) {
        if ( empty( $es['origins'][ $origin ] ) ) { throw new RuntimeException( "Missing translation for $origin." ); }
    }
}
foreach ( array( 'origin', 'meaning' ) as $key ) {
    if ( BabyNames::history( 'Sofía', array( $key => 'An editorial change' ) + $entries['Sofía'] ) ) {
        throw new RuntimeException( "An edited $key retained the reference note." );
    }
}
if ( 'Danish' !== $entries['Kaj']['origin'] || 'Literal meaning uncertain' !== $entries['Kaj']['meaning']
    || 'South Asian' !== $entries['Sai']['origin'] || 'Literal meaning uncertain' !== $entries['Sai']['meaning']
    || 'From Milan' !== $entries['Milano']['meaning'] || 'Voice' !== $entries['Vox']['meaning']
    || 'Sea in Hawaiian' !== $entries['Kai']['meaning'] || 'Depends on the characters used' !== $entries['Tadashi']['meaning']
    || 'The beginning or first power' !== $entries['Aadhya']['meaning'] || 'Wisdom' !== $entries['Sofía']['meaning'] ) {
    throw new RuntimeException( 'Name meanings were merged or lost.' );
}
WP_CLI::success( 'Verified English and Spanish coverage for all 5,655 spellings.' );

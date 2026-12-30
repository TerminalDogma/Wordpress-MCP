<?php
/** Use the same instructions and destination in both parts of the message. */
function msc_names_mail_content( string $kind, string $url ): array {
    [ $heading, $description, $button, $note, $detail ] = match ( $kind ) {
        '#edit' => array(
            msc_names_text( 'Your saved names', 'Tus nombres favoritos' ),
            msc_names_text( 'Use this private link to open your list, add names and put your favorites in order.', 'Usa este enlace privado para abrir tu lista, agregar nombres y ordenar tus favoritos.' ),
            msc_names_text( 'Open my list', 'Abrir mi lista' ),
            msc_names_text( 'Keep this email private.', 'Guarda este correo en privado.' ),
            msc_names_text( 'Anyone with this link can view and edit your list. Save this email so you can come back to it.', 'Quien tenga el enlace podrá ver y editar tu lista. Conserva este correo para volver a abrirla.' ),
        ),
        '#join' => array(
            msc_names_text( 'Compare your favorites', 'Comparen sus favoritos' ),
            msc_names_text( 'Your partner invited you to compare baby names. You’ll each see only the names you both like.', 'Tu pareja te invita a comparar nombres de bebés. Solo verán los nombres que les gustan a ambos.' ),
            msc_names_text( 'Compare names', 'Comparar nombres' ),
            msc_names_text( 'This invitation works once.', 'Esta invitación es de un solo uso.' ),
            msc_names_text( 'It expires seven days after your partner creates it.', 'El plazo de siete días empieza cuando tu pareja crea la invitación.' ),
        ),
        '#live' => array(
            msc_names_text( 'Names you both like', 'Nombres en común' ),
            msc_names_text( 'Your shared favorites appear in order, based on how you both ranked them.', 'Los nombres que más les gustan a los dos aparecen primero.' ),
            msc_names_text( 'See live matches', 'Ver coincidencias' ),
            msc_names_text( 'This list updates automatically.', 'La lista se actualiza automáticamente.' ),
            msc_names_text( 'Open this link again after either of you changes your list to see the latest matches.', 'Vuelve a abrir este enlace cuando alguno de los dos cambie su lista para ver las nuevas coincidencias.' ),
        ),
        '#combined' => array(
            msc_names_text( 'Your shared favorites', 'Sus favoritos en común' ),
            msc_names_text( 'These are the names you both liked, in order of your combined rankings.', 'Estos son los nombres que les gustaron a ambos, ordenados según las preferencias de los dos.' ),
            msc_names_text( 'View shared favorites', 'Ver favoritos en común' ),
            msc_names_text( 'Only matches are included.', 'Solo se incluyen las coincidencias.' ),
            msc_names_text( 'The order stays the same even if you change your lists later.', 'El orden se conserva aunque después cambien sus listas.' ),
        ),
        default => array(
            msc_names_text( 'A list of baby names for you', 'Una lista de nombres para ti' ),
            '#alpha' === $kind
                ? msc_names_text( 'Someone shared their favorite baby names with you in alphabetical order.', 'Alguien compartió contigo sus nombres favoritos en orden alfabético.' )
                : msc_names_text( 'Someone shared their list of baby names with you, starting with their top pick.', 'Alguien compartió contigo su lista de nombres de bebés, empezando por su favorito.' ),
            msc_names_text( 'View the list', 'Ver la lista' ),
            msc_names_text( 'You’re viewing a copy.', 'Esta es una copia.' ),
            msc_names_text( 'Saving a name to your own list leaves the original list unchanged.', 'Puedes guardar nombres en tu propia lista sin modificar la original.' ),
        ),
    };

    $site = msc_network_homepage_identity();
    $brand = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    [ $ink, $accent, $tint ] = match ( $site ) {
        'mamaslatinas' => array( '#552043', '#883d6b', '#fff2f6' ),
        'momtastic' => array( '#115358', '#115358', '#fff5ec' ),
        default => array( '#093d43', '#00747b', '#e6faf7' ),
    };
    // Email clients cannot reliably display SVGs or fetch a logo from localhost.
    $cid = "baby-names-$site@msc.local";
    $image = get_template_directory() . "/assets/network/baby-names-$site.png";
    $embeds = is_readable( $image ) ? array( $cid => $image ) : array();
    $plain = "$heading\n\n$description\n\n$note $detail\n\n$button\n$url";
    ob_start();
    ?>
<!doctype html>
<html lang="<?php echo msc_names_text( 'en', 'es' ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $heading ); ?></title>
<style>
@media only screen and (max-width:480px) {
    .outer { padding:12px 8px !important; }
    .content { padding:18px 20px 24px !important; }
    h1 { font-size:28px !important; line-height:34px !important; }
}
</style>
</head>
<body style="margin:0;padding:0;background:#f3f5f6">
<table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="#f3f5f6">
<tr><td class="outer" align="center" style="padding:32px 12px">
<!--[if mso]><table role="presentation" width="560" border="0" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
<table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="#ffffff" style="max-width:560px;border-radius:22px">
<tr><td align="center" style="font:bold 24px/42px Arial,sans-serif;color:<?php echo $ink; ?>">
    <?php if ( $embeds ) : ?>
    <img src="cid:<?php echo esc_attr( $cid ); ?>" alt="<?php echo esc_attr( $brand ); ?>" width="560" style="display:block;width:100%;max-width:560px;height:auto;border:0;border-radius:22px 22px 0 0">
    <?php else : ?>
    <?php echo esc_html( $brand ); ?>
    <?php endif; ?>
</td></tr>
<tr><td class="content" align="center" style="padding:20px 42px 36px;font-family:Arial,Helvetica,sans-serif;color:<?php echo $ink; ?>">
    <p style="margin:0 0 8px;font-size:12px;line-height:18px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:<?php echo $accent; ?>"><?php echo msc_names_text( 'Baby names', 'Nombres de bebés' ); ?></p>
    <h1 style="margin:0 0 14px;font:bold 34px/40px Georgia,serif;text-wrap:balance;color:<?php echo $ink; ?>"><?php echo esc_html( $heading ); ?></h1>
    <p style="margin:0 0 24px;font-size:17px;line-height:26px;color:#35454b"><?php echo esc_html( $description ); ?></p>
    <table role="presentation" border="0" cellspacing="0" cellpadding="0">
    <tr><td align="center" bgcolor="<?php echo $accent; ?>" style="border-radius:30px;mso-padding-alt:15px 26px">
        <a href="<?php echo esc_url( $url ); ?>" style="display:inline-block;background:<?php echo $accent; ?>;border-radius:30px;padding:15px 26px;font:bold 16px/22px Arial,sans-serif;color:#ffffff;text-decoration:none"><?php echo esc_html( $button ); ?>&nbsp;&nbsp;<span aria-hidden="true">&rarr;</span></a>
    </td></tr>
    </table>
    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr><td style="padding-top:30px">
        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="<?php echo $tint; ?>" style="border-radius:14px">
        <tr><td align="center" style="padding:18px 20px;font:15px/22px Arial,sans-serif;color:<?php echo $ink; ?>">
            <strong style="display:block;margin-bottom:4px"><?php echo esc_html( $note ); ?></strong>
            <?php echo esc_html( $detail ); ?>
        </td></tr>
        </table>
    </td></tr>
    </table>
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>
    <?php
    $html = trim( ob_get_clean() );
    return compact( 'html', 'plain', 'embeds' );
}

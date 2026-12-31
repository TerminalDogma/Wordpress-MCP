<?php
/** Use the same instructions and destination in both parts of the message. */
function msc_names_mail_content( string $kind, string $url, ?int $expires = null ): array {
    [ $preview, $heading, $description, $button, $note, $detail ] = match ( $kind ) {
        '#edit' => array(
            msc_names_text( 'Keep this email to reopen your list on any device. Only you should use this link.', 'Guarda este correo para abrir tu lista en cualquier dispositivo. Solo tú debes usar este enlace.' ),
            msc_names_text( 'Your saved names', 'Tus nombres favoritos' ),
            msc_names_text( 'Open your list to add names or change their order. Your changes save automatically.', 'Abre tu lista para agregar nombres o cambiar el orden. Tus cambios se guardan automáticamente.' ),
            msc_names_text( 'Open my list', 'Abrir mi lista' ),
            msc_names_text( 'Keep this email private.', 'Guarda este correo en privado.' ),
            msc_names_text( 'Anyone with this link can edit your list. Save this email, and use the partner invitation in your list to compare names.', 'Quien tenga el enlace podrá editar tu lista. Guarda este correo y usa la invitación de tu lista para comparar nombres con tu pareja.' ),
        ),
        '#join' => array(
            msc_names_text( 'Compare names without sharing your full list. No account needed.', 'Compara nombres sin compartir toda tu lista. No necesitas una cuenta.' ),
            msc_names_text( 'Compare your favorites', 'Comparen sus favoritos' ),
            msc_names_text( 'Open the invitation and tap a heart to save a name. You’ll see matches unless you both choose to share full lists.', 'Abre la invitación y toca un corazón para guardar un nombre. Solo verán coincidencias a menos que ambos decidan compartir sus listas.' ),
            msc_names_text( 'Open invitation', 'Abrir invitación' ),
            msc_names_text( 'This invitation works once.', 'Esta invitación es de un solo uso.' ),
            $expires
                ? sprintf( msc_names_text( 'Use it before %s.', 'Úsala antes del %s.' ), wp_date( msc_names_text( 'M j, Y, g:i a T', 'd/m/Y, H:i T' ), $expires ) )
                : msc_names_text( 'It expires seven days after your partner creates it.', 'Vence siete días después de su creación.' ),
        ),
        '#live' => array(
            msc_names_text( 'This link shows your latest matches as either of you updates your list.', 'Este enlace muestra las coincidencias cuando cualquiera de los dos cambia su lista.' ),
            msc_names_text( 'Names you both like', 'Nombres en común' ),
            msc_names_text( 'Your shared favorites appear in order, based on how you both ranked them.', 'Los nombres que más les gustan a los dos aparecen primero.' ),
            msc_names_text( 'See live matches', 'Ver coincidencias' ),
            msc_names_text( 'This list updates automatically.', 'La lista se actualiza automáticamente.' ),
            msc_names_text( 'Open this link again after either of you changes your list to see the latest matches.', 'Vuelve a abrir este enlace cuando alguno de los dos cambie su lista para ver las nuevas coincidencias.' ),
        ),
        '#combined' => array(
            msc_names_text( 'See the names you both picked, in the order you ranked them together.', 'Consulta los nombres que eligieron los dos en el orden de sus preferencias conjuntas.' ),
            msc_names_text( 'Your shared favorites', 'Sus favoritos en común' ),
            msc_names_text( 'These are the names you both liked, in order of your combined rankings.', 'Estos son los nombres que les gustaron a ambos, ordenados según las preferencias de los dos.' ),
            msc_names_text( 'View shared favorites', 'Ver favoritos en común' ),
            msc_names_text( 'Only matches are included.', 'Solo se incluyen las coincidencias.' ),
            msc_names_text( 'The order stays the same even if you change your lists later.', 'El orden se conserva aunque después cambien sus listas.' ),
        ),
        default => array(
            msc_names_text( 'Open the list and tap a heart to save your own favorites.', 'Abre la lista y toca un corazón para guardar tus favoritos.' ),
            '#alpha' === $kind
                ? msc_names_text( 'Baby names from A to Z', 'Nombres de la A a la Z' )
                : msc_names_text( 'A ranked list of baby names', 'Nombres en orden de preferencia' ),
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
    [ $ink, $accent, $tint, $highlight, $panel ] = match ( $site ) {
        'mamaslatinas' => array( '#552043', '#883d6b', '#fff2f6', '#ffbfda', '#422338' ),
        'momtastic' => array( '#115358', '#115358', '#fff5ec', '#fdc8ad', '#36302d' ),
        default => array( '#093d43', '#00747b', '#e6faf7', '#60e4df', '#16373c' ),
    };
    // Email clients cannot reliably display SVGs or fetch a logo from localhost.
    $cid = "baby-names-$site@msc.local";
    $image = get_template_directory() . "/assets/network/baby-names-$site.png";
    $embeds = is_readable( $image ) ? array( $cid => $image ) : array();
    $privacy = msc_names_privacy_url();
    $notice = msc_names_text( 'Someone requested this link for your email address.', 'Alguien solicitó este enlace para tu correo.' );
    $policy = msc_names_text( 'Privacy policy', 'Política de privacidad' );
    $plain = "$heading\n\n$description\n\n$note $detail\n\n$notice\n$policy\n$privacy\n\n$button\n$url";
    $lang = msc_names_text( 'en', 'es' );
    ob_start();
    ?>
<!doctype html>
<html lang="<?php echo $lang; ?>" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<meta name="x-apple-disable-message-reformatting">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $heading ); ?></title>
<!--[if mso]>
<xml xmlns:o="urn:schemas-microsoft-com:office:office"><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml>
<![endif]-->
<style>
:root { color-scheme:light dark; }
.bn-action:focus { outline:3px solid <?php echo $ink; ?>; outline-offset:4px; }
@media only screen and (max-width:480px) {
    .bn-outer { padding:12px 8px !important; }
    .bn-content { padding:18px 20px 24px !important; }
}
@media only screen and (min-width:481px) {
    .bn-heading { font-size:34px !important; }
}
@media (prefers-color-scheme: dark) {
    .bn-canvas { background-color:#101619 !important; }
    .bn-card { background-color:#1c2529 !important; }
    .bn-title, .bn-heading { color:#ffffff !important; }
    .bn-copy { color:#e2e9ec !important; }
    .bn-label { color:<?php echo $highlight; ?> !important; }
    .bn-button, .bn-action { background-color:<?php echo $highlight; ?> !important; color:<?php echo $ink; ?> !important; }
    .bn-action:focus { outline-color:#ffffff !important; }
    .bn-note { background-color:<?php echo $panel; ?> !important; color:#f5f8fa !important; }
}
@media (forced-colors: active) {
    .bn-action { border:2px solid LinkText; text-decoration:underline !important; }
}
</style>
</head>
<body class="bn-canvas" style="margin:0;padding:0;background-color:#f3f5f6">
<div role="article" aria-roledescription="<?php echo msc_names_text( 'email', 'correo electrónico' ); ?>" aria-label="<?php echo esc_attr( $heading ); ?>" lang="<?php echo $lang; ?>" dir="ltr">
<div aria-hidden="true" style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all"><?php echo esc_html( $preview ); ?></div>
<table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" class="bn-canvas" bgcolor="#f3f5f6">
<tr><td class="bn-outer" align="center" style="padding:32px 12px">
<!--[if mso]><table role="presentation" width="560" border="0" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
<table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" class="bn-card" bgcolor="#ffffff" style="max-width:560px;table-layout:fixed;border-radius:22px">
<tr><td class="bn-title" align="center" style="font:bold 24px/1.5 Arial,sans-serif;color:<?php echo $ink; ?>">
    <?php if ( $embeds ) : ?>
    <img src="cid:<?php echo esc_attr( $cid ); ?>" alt="<?php echo esc_attr( $brand ); ?>" width="560" style="display:block;width:100%;max-width:560px;height:auto;border:0;border-radius:22px 22px 0 0">
    <?php else : ?>
    <?php echo esc_html( $brand ); ?>
    <?php endif; ?>
</td></tr>
<tr><td class="bn-content" align="center" style="padding:20px 7% 36px;word-wrap:break-word;overflow-wrap:anywhere;font-family:Arial,Helvetica,sans-serif;color:<?php echo $ink; ?>">
    <p class="bn-label" style="margin:0 0 8px;font-size:12px;line-height:1.5;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:<?php echo $accent; ?>"><?php echo msc_names_text( 'Baby names', 'Nombres de bebés' ); ?></p>
    <h1 class="bn-heading" style="margin:0 0 14px;font:bold 28px/1.2 Georgia,serif;text-wrap:balance;color:<?php echo $ink; ?>"><?php echo esc_html( $heading ); ?></h1>
    <p class="bn-copy" style="margin:0 0 24px;font-size:17px;line-height:1.55;color:#35454b"><?php echo esc_html( $description ); ?></p>
    <table role="presentation" border="0" cellspacing="0" cellpadding="0">
    <tr><td class="bn-button" align="center" bgcolor="<?php echo $accent; ?>" style="border-radius:30px">
        <a class="bn-action" href="<?php echo esc_url( $url ); ?>" style="display:inline-block;background-color:<?php echo $accent; ?>;border-radius:30px;padding:15px 26px;font:bold 16px/1.4 Arial,sans-serif;color:#ffffff;text-decoration:none">
            <!--[if mso]><i style="mso-font-width:150%;mso-text-raise:30pt" hidden>&emsp;</i><span style="mso-text-raise:50%"><![endif]-->
            <span style="mso-text-raise:15pt"><?php echo esc_html( $button ); ?>&nbsp;<span aria-hidden="true">&rarr;</span></span>
            <!--[if mso]></span><i style="mso-font-width:150%" hidden>&emsp;&#8203;</i><![endif]-->
        </a>
    </td></tr>
    </table>
    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr><td style="padding-top:30px">
        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" class="bn-note" bgcolor="<?php echo $tint; ?>" style="border-radius:14px">
        <tr><td class="bn-note" align="center" style="border-radius:14px;padding:18px 5%;font:16px/1.5 Arial,sans-serif;color:<?php echo $ink; ?>">
            <strong style="display:block;margin-bottom:4px"><?php echo esc_html( $note ); ?></strong>
            <?php echo esc_html( $detail ); ?>
        </td></tr>
        </table>
    </td></tr>
    </table>
    <p class="bn-copy" style="margin:22px 0 0;font:14px/1.5 Arial,sans-serif;text-align:center;color:#35454b">
        <?php echo esc_html( $notice ); ?><br>
        <a class="bn-heading" style="color:<?php echo $ink; ?>;text-decoration:underline" href="<?php echo esc_url( $privacy ); ?>"><?php echo esc_html( $policy ); ?></a>
    </p>
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</div>
</body>
</html>
    <?php
    $html = trim( ob_get_clean() );
    return compact( 'html', 'plain', 'embeds' );
}

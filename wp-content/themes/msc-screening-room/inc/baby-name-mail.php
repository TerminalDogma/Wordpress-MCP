<?php
use MSC\BabyNames;

function msc_names_mail_local(): bool {
    return 'local' === wp_get_environment_type() && getenv( 'WORDPRESS_URL' ) && ! getenv( 'MSC_NAMES_SMTP_HOST' );
}

/** Never accept a destination URL, subject, or message from the browser. */
function msc_names_mail_link_valid( string $fragment, string $key, ?int &$expires = null ): bool {
    $expires = null;
    if ( preg_match( '/^#(ranked|alpha|combined)=([a-zA-Z0-9_%~,-]+)$/D', $fragment, $parts ) ) {
        $slugs = explode( ',', $parts[2] );
        if ( count( $slugs ) > 500 || count( array_unique( $slugs ) ) !== count( $slugs ) ) { return false; }
        foreach ( array_chunk( $slugs, 100 ) as $batch ) {
            foreach ( $batch as $slug ) {
                if ( '' === $slug || strlen( $slug ) > 200 ) { return false; }
            }
            if ( array_diff( $batch, wp_list_pluck( msc_names_public_profiles( $batch ), 'post_name' ) ) ) { return false; }
        }
        return true;
    }
    if ( ! preg_match( '/^#(edit|join|live)=([0-9a-f]{64})(?:\.([0-9a-f]{64}))?$/D', $fragment, $parts ) ) { return false; }
    $token = $parts[3] ?? '';
    $result = msc_names_list_action( array(
        'action' => 'state', 'id' => hash( 'sha256', 'pair:' . $parts[2] ),
        'key' => 'edit' === $parts[1] ? $token : $key,
    ) );
    if ( is_wp_error( $result ) ) { return false; }
    $state = $result->get_data();
    if ( 'join' === $parts[1] ) {
        if ( ! $state['waiting'] || ! hash_equals( $state['pending'], hash( 'sha256', $token ) ) ) { return false; }
        // A resend keeps the original invitation deadline, even on the last day.
        $expires = $state['expires'];
        return true;
    }
    return match ( $parts[1] ) {
        'live' => $state['paired'] && hash_equals( $state['connection'], $token ),
        'edit' => true,
    };
}

/** Limit anonymous sends across all publications without storing the address. */
function msc_names_mail_allowed( string $email ): bool {
    $limits = array(
        'ip:' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) => msc_names_mail_local() ? 300 : 20,
        'to:' . strtolower( $email ) => 6,
    );
    foreach ( $limits as $identity => $limit ) {
        $bucket = 'msc_bn_mail_' . wp_hash( $identity );
        $window = get_site_transient( $bucket );
        if ( ! $window || $window['end'] <= time() ) {
            $window = array( 'end' => time() + HOUR_IN_SECONDS, 'count' => 0 );
        }
        if ( $window['count'] >= $limit ) { return false; }
        ++$window['count'];
        set_site_transient( $bucket, $window, max( 1, $window['end'] - time() ) );
    }
    return true;
}

/** Apply demo SMTP settings only to this message. A regular installation can use its existing mail transport. */
function msc_names_send_mail( string $email, string $subject, array $content ): bool {
    global $phpmailer;
    $local = msc_names_mail_local();
    $host = $local ? 'mailpit' : getenv( 'MSC_NAMES_SMTP_HOST' );
    $security = $local ? '' : ( getenv( 'MSC_NAMES_SMTP_SECURITY' ) ?: 'tls' );
    $port = $local ? 1025 : (int) ( getenv( 'MSC_NAMES_SMTP_PORT' ) ?: 587 );
    $headers = array( 'Content-Type: text/html; charset=UTF-8' );
    if ( $host ) {
        $from = $local ? 'names@example.test' : getenv( 'MSC_NAMES_SMTP_FROM' );
        if ( ! is_email( $from ) || $port < 1 || $port > 65535 || ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
            || ( ! $local && ( ! in_array( $security, array( 'tls', 'ssl' ), true ) || ! getenv( 'MSC_NAMES_SMTP_USER' ) || ! getenv( 'MSC_NAMES_SMTP_PASSWORD' ) ) ) ) {
            return false;
        }
        $headers[] = 'From: ' . $from;
    }
    $plain = $content['plain'];
    $configure = static function ( $mailer ) use ( $host, $local, $security, $port, $plain ) {
        $mailer->AltBody = $plain;
        // Keep long snapshot URLs intact even when the SMTP server wraps lines.
        $mailer->Encoding = 'base64';
        if ( ! $host ) { return; }
        $mailer->isSMTP();
        $mailer->FromName = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $mailer->Host = $host;
        $mailer->Port = $port;
        $mailer->Timeout = 10;
        $mailer->SMTPSecure = $security;
        $mailer->SMTPAutoTLS = ! $local;
        $mailer->SMTPAuth = ! $local;
        if ( ! $local ) {
            $mailer->Username = getenv( 'MSC_NAMES_SMTP_USER' );
            $mailer->Password = getenv( 'MSC_NAMES_SMTP_PASSWORD' );
        }
    };
    $original = $phpmailer;
    $phpmailer = null;
    add_action( 'phpmailer_init', $configure, 100 );
    try {
        return wp_mail( $email, $subject, $content['html'], $headers, array(), $content['embeds'] );
    } finally {
        remove_action( 'phpmailer_init', $configure, 100 );
        $phpmailer = $original;
    }
}

function msc_names_email( WP_REST_Request $request ): WP_REST_Response {
    $reply = static fn( $status ) => new WP_REST_Response( array( 'sent' => 200 === $status ), $status, array( 'Cache-Control' => 'private, no-store' ) );
    if ( ! $request->is_json_content_type() || ! preg_match( '~^https?://[^/]+~', home_url(), $origin )
        || $origin[0] !== $request->get_header( 'origin' ) ) { return $reply( 403 ); }
    $data = $request->get_json_params();
    $email = $data['email'] ?? '';
    $fragment = $data['fragment'] ?? '';
    $key = $data['key'] ?? '';
    if ( ! is_string( $email ) || strlen( $email ) > 254 || ! is_email( $email ) || preg_match( '/[\s,;]/', $email )
        || ! is_string( $fragment ) || strlen( $fragment ) > 16000 || ! is_string( $key ) ) { return $reply( 400 ); }
    if ( isset( $data['start'] ) ) {
        if ( ! in_array( $data['start'], array( 'create', 'join' ), true )
            || ! preg_match( '/^#edit=([a-f0-9]{64})\.([a-f0-9]{64})$/D', $fragment, $parts ) ) {
            return $reply( 400 );
        }
        if ( ! msc_names_mail_allowed( $email ) ) { return $reply( 429 ); }
        // Derive the list and editor from the exact link we send. Keep addresses and
        // link secrets out of list storage. A rejected message must not use up an invite.
        $list = array(
            'action' => $data['start'], 'id' => hash( 'sha256', 'pair:' . $parts[1] ),
            'key' => $parts[2], 'items' => $data['items'] ?? null, 'invite' => $data['invite'] ?? null,
        );
        try {
            return MSC\Database::transaction( static function () use ( $list, $email, $fragment, $reply ) {
                $result = msc_names_list_action( $list );
                if ( is_wp_error( $result ) ) { return $reply( $result->get_error_data()['status'] ); }
                if ( ! msc_names_deliver_link( $email, $fragment ) ) {
                    throw new RuntimeException( 'Private link send failed.' );
                }
                $result->set_data( array( 'sent' => true ) + $result->get_data() );
                return $result;
            } );
        } catch ( Throwable $error ) {
            return $reply( 503 );
        }
    }
    if ( ! msc_names_mail_link_valid( $fragment, $key, $expires ) ) { return $reply( 410 ); }
    if ( ! msc_names_mail_allowed( $email ) ) { return $reply( 429 ); }
    return $reply( msc_names_deliver_link( $email, $fragment, $expires ) ? 200 : 503 );
}

function msc_names_deliver_link( string $email, string $fragment, ?int $expires = null ): bool {
    $kind = explode( '=', $fragment, 2 )[0];
    // Put the purpose first so a narrow inbox can distinguish the links.
    $subject = match ( $kind ) {
        '#edit' => msc_names_text( 'Your private edit link', 'Tu enlace privado de edición' ),
        '#join' => msc_names_text( 'Invitation to compare favorites', 'Invitación para comparar favoritos' ),
        '#live' => msc_names_text( 'Your live matches', 'Tus coincidencias en vivo' ),
        '#combined' => msc_names_text( 'Your combined ranking', 'Sus favoritos en común' ),
        '#alpha' => msc_names_text( 'Shared list from A to Z', 'Lista compartida de la A a la Z' ),
        '#ranked' => msc_names_text( 'Shared list in order of preference', 'Lista en orden de preferencia' ),
    };
    $subject .= ' — ' . msc_names_text( 'Baby names', 'Nombres de bebés' ) . ' · ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
    require_once __DIR__ . '/baby-name-email-template.php';
    $url = get_post_type_archive_link( BabyNames::TYPE ) . $fragment;
    return msc_names_send_mail( $email, $subject, msc_names_mail_content( $kind, $url, $expires ) );
}

function msc_names_mail_dialog(): void {
    $local = msc_names_mail_local();
    $mine = msc_names_text( 'Your email address', 'Tu correo electrónico' );
    $recipient = msc_names_text( 'Recipient’s email address', 'Correo del destinatario' );
    $copy = msc_names_text( 'Send copy', 'Enviar copia' );
    $forms = array(
        'edit' => array(
            'title' => msc_names_text( 'Your private edit link', 'Tu enlace privado de edición' ),
            'note' => msc_names_text( 'Send this only to yourself. Anyone with the link can change your list.', 'Envíate este enlace solo a ti. Quien lo tenga podrá cambiar tu lista.' ),
            'label' => $mine, 'button' => msc_names_text( 'Email me my link', 'Enviarme el enlace' ),
        ),
        'join' => array(
            'title' => msc_names_text( 'Invite your partner', 'Invita a tu pareja' ),
            'note' => msc_names_text( 'This link works once. At first, you’ll see only the names you both save.', 'El enlace es de un solo uso. Al principio solo verán los nombres que ambos guarden.' ),
            'label' => msc_names_text( 'Your partner’s email address', 'Correo de tu pareja' ),
            'button' => msc_names_text( 'Send invitation', 'Enviar invitación' ),
        ),
        'live' => array(
            'title' => msc_names_text( 'Share live matches', 'Compartir coincidencias en vivo' ),
            'note' => msc_names_text( 'Anyone with the link can see your current and future matches, but can’t edit either list.', 'Quien tenga el enlace podrá ver las coincidencias actuales y futuras, sin editar las listas.' ),
            'label' => $recipient, 'button' => msc_names_text( 'Send live link', 'Enviar enlace' ),
        ),
        'combined' => array(
            'title' => msc_names_text( 'Share matches only', 'Compartir solo coincidencias' ),
            'note' => msc_names_text( 'This copy includes only your matches in combined order. It won’t update when your lists change.', 'Esta copia solo incluye sus coincidencias en orden conjunto. No se actualizará si cambian sus listas.' ),
            'label' => $recipient, 'button' => $copy,
        ),
        'ranked' => array(
            'title' => msc_names_text( 'Share your ranked list', 'Compartir tu lista en orden de preferencia' ),
            'note' => msc_names_text( 'Anyone with this link can see your full list in your preferred order. Later changes stay private.', 'Quien tenga el enlace verá toda tu lista en tu orden de preferencia. Los cambios posteriores serán privados.' ),
            'label' => $recipient, 'button' => $copy,
        ),
        'alpha' => array(
            'title' => msc_names_text( 'Share your list from A to Z', 'Compartir tu lista de la A a la Z' ),
            'note' => msc_names_text( 'Anyone with this link can see your full list in alphabetical order. Your ranking and later changes stay private.', 'Quien tenga el enlace verá toda tu lista en orden alfabético. Tu orden de preferencia y los cambios posteriores serán privados.' ),
            'label' => $recipient, 'button' => $copy,
        ),
    );
    ?>
    <div class="bn-mail-receipt" hidden>
        <span aria-live="polite"></span>
        <button type="button"><?php echo esc_html( msc_names_text( 'View my list', 'Ver mi lista' ) ); ?> →</button>
    </div>
    <dialog class="bn-email-dialog" aria-labelledby="bn-email-title" aria-describedby="bn-email-note"
        data-api="<?php echo esc_url( rest_url( 'msc/v1/baby-names/email' ) ); ?>"
        data-local="<?php echo (int) $local; ?>"
        data-forms="<?php echo esc_attr( wp_json_encode( $forms, JSON_UNESCAPED_UNICODE ) ); ?>"
        data-start="<?php echo esc_attr( msc_names_text( 'Save your names', 'Guarda tus favoritos' ) ); ?>"
        data-single="<?php echo esc_attr( msc_names_text( 'Save %s', 'Guardar %s' ) ); ?>"
        data-one="<?php echo esc_attr( msc_names_text( 'Review 1 name', 'Revisar 1 nombre' ) ); ?>"
        data-many="<?php echo esc_attr( msc_names_text( 'Review %d names', 'Revisar %d nombres' ) ); ?>"
        data-start-note="<?php echo esc_attr( msc_names_text( 'We’ll email you a private link. Keep it to open your list on any device. Future changes save automatically.', 'Te enviaremos un enlace privado. Guárdalo para abrir tu lista en cualquier dispositivo. Los cambios se guardan automáticamente.' ) ); ?>"
        data-new-note="<?php echo esc_attr( msc_names_text( 'We’ll email you a private link for this new list. To edit an existing list, use the link in your earlier email.', 'Te enviaremos un enlace privado para esta lista nueva. Para editar otra lista, usa el enlace de tu correo anterior.' ) ); ?>"
        data-connect-note="<?php echo esc_attr( msc_names_text( 'We’ll email you a private edit link. You’ll start with matches only.', 'Te enviaremos un enlace privado de edición. Al principio solo verán las coincidencias.' ) ); ?>"
        data-submit="<?php echo esc_attr( msc_names_text( 'Save and email me', 'Guardar y enviarme el enlace' ) ); ?>"
        data-sending="<?php echo esc_attr( msc_names_text( 'Sending…', 'Enviando…' ) ); ?>"
        data-sent="<?php echo esc_attr( $local ? msc_names_text( 'Email sent to the test inbox.', 'Correo enviado al buzón de prueba.' ) : msc_names_text( 'Email sent.', 'Correo enviado.' ) ); ?>"
        data-invalid="<?php echo esc_attr( msc_names_text( 'Enter one valid email address.', 'Escribe una dirección de correo válida.' ) ); ?>"
        data-inactive="<?php echo esc_attr( msc_names_text( 'This link is no longer available. Check your list and try again.', 'Este enlace ya no está disponible. Revisa tu lista e inténtalo de nuevo.' ) ); ?>"
        data-limited="<?php echo esc_attr( msc_names_text( 'Too many emails. Try again in an hour.', 'Demasiados correos. Inténtalo de nuevo en una hora.' ) ); ?>"
        data-error="<?php echo esc_attr( msc_names_text( 'We couldn’t confirm the send. Check your inbox before trying again.', 'No pudimos confirmar el envío. Revisa tu correo antes de volver a intentarlo.' ) ); ?>">
        <form method="dialog">
            <div class="bn-mail-heading">
                <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                    <rect x="2" y="4.5" width="20" height="15" rx="3"/><path d="m3 6 9 7 9-7"/>
                </svg>
                <h2 id="bn-email-title"></h2>
            </div>
            <p id="bn-email-note"></p>
            <details class="bn-mail-preview" hidden>
                <summary></summary>
                <ol></ol>
            </details>
            <label><span></span>
                <input type="email" maxlength="254" autocomplete="email" autocapitalize="none" spellcheck="false" aria-describedby="bn-email-remember bn-email-status" required autofocus>
            </label>
            <p id="bn-email-remember" hidden><?php echo esc_html( msc_names_text(
                'Anyone using this browser can edit your list until you sign out.',
                'Quien use este navegador podrá editar tu lista hasta que cierres sesión.'
            ) ); ?></p>
            <div class="bn-mail-privacy">
                <p><?php echo esc_html( msc_names_text( 'We use the address to send this link and prevent abuse.', 'Usamos el correo para enviar el enlace y prevenir abusos.' ) ); ?>
                    <?php msc_names_privacy_link(); ?></p>
                <details>
                    <summary><?php echo esc_html( msc_names_text( 'How we store lists', 'Cómo guardamos las listas' ) ); ?></summary>
                    <p><?php echo esc_html( msc_names_text(
                        'We keep encrypted names in your chosen order until you delete the list. Download or delete it in My list. Sent copies can’t be recalled.',
                        'Guardamos los nombres cifrados en el orden que elijas hasta que borres la lista. En Mi lista puedes descargarla o borrarla. Las copias enviadas no se pueden retirar.'
                    ) ); ?></p>
                </details>
            </div>
            <p id="bn-email-status" role="status"></p>
            <div class="bn-mail-actions">
                <button type="submit" class="bn-button"></button>
                <button type="button" class="bn-button"><?php echo esc_html( msc_names_text( 'Cancel', 'Cancelar' ) ); ?></button>
            </div>
            <?php if ( $local ) : ?>
                <p class="bn-mail-demo"><?php echo esc_html( msc_names_text( 'Demo only. Emails go to the local test inbox.', 'Demo local. Los correos van al buzón de prueba.' ) ); ?></p>
            <?php endif; ?>
        </form>
    </dialog>
    <?php
}

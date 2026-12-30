<?php
use MSC\BabyNames;

function msc_names_mail_local(): bool {
    return 'local' === wp_get_environment_type() && getenv( 'WORDPRESS_URL' ) && ! getenv( 'MSC_NAMES_SMTP_HOST' );
}

/** Never accept a destination URL, subject, or message from the browser. */
function msc_names_mail_link_valid( string $fragment, string $key ): bool {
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
    return match ( $parts[1] ) {
        'join' => $state['waiting'] && hash_equals( $state['pending'], hash( 'sha256', $token ) ),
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
function msc_names_send_mail( string $email, string $subject, string $body ): bool {
    global $phpmailer;
    $local = msc_names_mail_local();
    $host = $local ? 'mailpit' : getenv( 'MSC_NAMES_SMTP_HOST' );
    $security = $local ? '' : ( getenv( 'MSC_NAMES_SMTP_SECURITY' ) ?: 'tls' );
    $port = $local ? 1025 : (int) ( getenv( 'MSC_NAMES_SMTP_PORT' ) ?: 587 );
    $headers = array( 'Content-Type: text/plain; charset=UTF-8' );
    if ( $host ) {
        $from = $local ? 'names@example.test' : getenv( 'MSC_NAMES_SMTP_FROM' );
        if ( ! is_email( $from ) || $port < 1 || $port > 65535 || ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
            || ( ! $local && ( ! in_array( $security, array( 'tls', 'ssl' ), true ) || ! getenv( 'MSC_NAMES_SMTP_USER' ) || ! getenv( 'MSC_NAMES_SMTP_PASSWORD' ) ) ) ) {
            return false;
        }
        $headers[] = 'From: ' . $from;
    }
    $configure = static function ( $mailer ) use ( $host, $local, $security, $port ) {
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
        return wp_mail( $email, $subject, $body, $headers );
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
    if ( ! msc_names_mail_link_valid( $fragment, $key ) ) { return $reply( 410 ); }
    if ( ! msc_names_mail_allowed( $email ) ) { return $reply( 429 ); }
    return $reply( msc_names_deliver_link( $email, $fragment ) ? 200 : 503 );
}

function msc_names_deliver_link( string $email, string $fragment ): bool {
    $kind = explode( '=', $fragment, 2 )[0];
    $intro = match ( $kind ) {
        '#edit' => msc_names_text( 'Keep this email private. Anyone with this link can open and edit your saved names.', 'Guarda este correo en privado. Quien tenga el enlace podrá ver y editar tus favoritos.' ),
        '#join' => msc_names_text( 'Your partner invited you to compare baby names. This invitation works once within seven days of creation. Only matches are shared.', 'Tu pareja te invita a comparar nombres de bebés. La invitación funciona una vez durante siete días desde su creación. Solo se comparten las coincidencias.' ),
        '#live' => msc_names_text( 'View the names you both like. This link updates as you save changes.', 'Consulta los nombres que les gustan a ambos. Este enlace se actualiza al guardar cambios.' ),
        '#combined' => msc_names_text( 'Here are the names you both like, in combined order.', 'Estos son los nombres que les gustan a ambos en orden conjunto.' ),
        default => msc_names_text( 'Someone shared a list of baby names with you.', 'Alguien compartió una lista de nombres de bebés contigo.' ),
    };
    $subject = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' — ' . msc_names_text( 'Baby names', 'Nombres de bebés' );
    // Make private access easy to distinguish from invitations in an inbox.
    $subject .= match ( $kind ) {
        '#edit' => msc_names_text( ' — Your private edit link', ' — Tu enlace privado de edición' ),
        '#join' => msc_names_text( ' — Partner invitation', ' — Invitación de tu pareja' ),
        '#live' => msc_names_text( ' — Live matches', ' — Coincidencias en vivo' ),
        '#combined' => msc_names_text( ' — Shared favorites', ' — Favoritos en común' ),
        default => msc_names_text( ' — Shared list', ' — Lista compartida' ),
    };
    $body = $intro . "\n\n" . get_post_type_archive_link( BabyNames::TYPE ) . $fragment;
    return msc_names_send_mail( $email, $subject, $body );
}

function msc_names_mail_dialog(): void {
    $local = msc_names_mail_local();
    ?>
    <dialog class="bn-email-dialog" aria-labelledby="bn-email-title" aria-describedby="bn-email-note"
        data-api="<?php echo esc_url( rest_url( 'msc/v1/baby-names/email' ) ); ?>"
        data-local="<?php echo (int) $local; ?>"
        data-start="<?php echo esc_attr( msc_names_text( 'Save your names', 'Guarda tus favoritos' ) ); ?>"
        data-start-note="<?php echo esc_attr( msc_names_text( 'Enter your email to save your list. We’ll send you a private link to open and edit it. Keep that email.', 'Escribe tu correo para guardar tus favoritos. Te enviaremos un enlace privado para abrir y editar la lista. Guarda ese correo.' ) ); ?>"
        data-new-note="<?php echo esc_attr( msc_names_text( 'Enter your email to save these favorites as a new list. To change an existing list, open the private link from your earlier email.', 'Escribe tu correo para guardar estos favoritos como una lista nueva. Para cambiar una lista existente, abre el enlace privado del correo anterior.' ) ); ?>"
        data-connect-note="<?php echo esc_attr( msc_names_text( 'Enter your email to connect your list and receive your private edit link. Your partner will see only the names you both like.', 'Escribe tu correo para conectar tu lista y recibir tu enlace privado de edición. Tu pareja solo verá las coincidencias.' ) ); ?>"
        data-submit="<?php echo esc_attr( msc_names_text( 'Save and email me', 'Guardar y enviarme el enlace' ) ); ?>"
        data-self="<?php echo esc_attr( msc_names_text( 'Use your own email address. Anyone with this link can edit your list.', 'Usa tu propio correo electrónico. Quien tenga el enlace podrá editar tu lista.' ) ); ?>"
        data-other="<?php echo esc_attr( msc_names_text( 'Check the address before sending. Anyone with the link can open it.', 'Revisa la dirección antes de enviar. Cualquier persona con el enlace puede abrirlo.' ) ); ?>"
        data-sending="<?php echo esc_attr( msc_names_text( 'Sending…', 'Enviando…' ) ); ?>"
        data-sent="<?php echo esc_attr( $local ? msc_names_text( 'Sent to the local test inbox.', 'Enviado al buzón de prueba local.' ) : msc_names_text( 'Email sent.', 'Correo enviado.' ) ); ?>"
        data-invalid="<?php echo esc_attr( msc_names_text( 'Enter one valid email address.', 'Escribe una dirección de correo válida.' ) ); ?>"
        data-inactive="<?php echo esc_attr( msc_names_text( 'This link is no longer available. Check your list and try again.', 'Este enlace ya no está disponible. Revisa tu lista e inténtalo de nuevo.' ) ); ?>"
        data-limited="<?php echo esc_attr( msc_names_text( 'Too many emails. Try again in an hour.', 'Demasiados correos. Inténtalo de nuevo en una hora.' ) ); ?>"
        data-error="<?php echo esc_attr( msc_names_text( 'We couldn’t confirm delivery. Keep this tab open and try again later.', 'No pudimos confirmar el envío. Mantén esta pestaña abierta e inténtalo más tarde.' ) ); ?>">
        <form method="dialog">
            <h2 id="bn-email-title"></h2>
            <p id="bn-email-note"></p>
            <?php if ( $local ) : ?>
                <p><?php echo esc_html( msc_names_text( 'This demo sends only to the local test inbox.', 'Esta demo solo envía al buzón de prueba local.' ) ); ?></p>
            <?php endif; ?>
            <p class="bn-remember" hidden><?php echo esc_html( msc_names_text(
                'Anyone using this browser can edit your list until you sign out.',
                'Quien use este navegador podrá editar tu lista hasta que cierres sesión.'
            ) ); ?></p>
            <label><?php echo esc_html( msc_names_text( 'Email address', 'Correo electrónico' ) ); ?>
                <input type="email" maxlength="254" autocomplete="email" required autofocus>
            </label>
            <p role="status"></p>
            <button type="submit" class="bn-button"><?php echo esc_html( msc_names_text( 'Send email', 'Enviar correo' ) ); ?></button>
            <button type="button" class="bn-button"><?php echo esc_html( msc_names_text( 'Cancel', 'Cancelar' ) ); ?></button>
        </form>
    </dialog>
    <?php
}

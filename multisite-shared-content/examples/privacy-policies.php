<?php
/** Set up local WordPress privacy pages. Never replace an editor's policy or draft. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! is_multisite() || 'local' !== wp_get_environment_type() || ! is_super_admin() ) {
    throw new RuntimeException( 'Run as a network administrator on the local demo.' );
}

$policies = json_decode( file_get_contents( __DIR__ . '/privacy-policies.json' ), true, 512, JSON_THROW_ON_ERROR );
// Evolve's CafeMom notice explicitly lists MamásLatinas.
$policies['mamaslatinas'] = $policies['cafemom'];
$legacy = array_combine( array( 'site-a', 'site-b', 'site-c', 'site-d', 'site-e', 'site-f' ),
    array( 'comingsoon', 'superherohype', 'gamerevolution', 'playstationlifestyle', 'dogtime', 'realitytea' ) );

$main_notice = <<<'HTML'
<h2>About this demo</h2>
<p>This is the local WordPress network administration site. Use test information only. Each publication has its own privacy policy.</p>
<p>WordPress stores account details, edits and revisions in the local database and uses cookies for sign-in and preferences. Administrators can access site data. Server logs may include IP addresses and requested pages. Test mail may be visible to anyone with access to the local inbox.</p>
<p>For access, corrections or deletion, contact the person who provided this demo. Network administrators can process requests under Tools in WordPress. Review storage, email delivery and retention settings before using this installation with real personal data.</p>
HTML;
$names_notice = <<<'HTML'
<h2>Baby name lists in this demo</h2>
<p>We use your email to send the link you request. If someone sends you a list or invitation, they supplied your address. We don’t add it to a mailing list or store it with your names. The mail service handles the address and link. Anyone with access to the local test inbox can read test messages. To prevent abuse, we count requests for an hour using hashed email addresses and IP addresses.</p>
<p>This browser remembers access and can keep a local copy of your names until you sign out. Anyone with your private link can edit the list. The server keeps your encrypted names in the order you chose, along with list settings, until you delete the list. In My list you can change your choices, download your names, replace links, disconnect or delete your list.</p>
<p>Invitations expire after seven days. Partners see matches. In Compare, both partners can agree to share all names and rankings. Either can turn sharing off. We record each current choice and when it changed. Live matches links show only matches. Deleting a list stops access to it and keeps your partner’s names intact. Sent copies and emails cannot be recalled.</p>
HTML;
$names_es = <<<'HTML'
<h2>Listas de nombres en esta demo</h2>
<p>Usamos tu correo para enviar el enlace que solicites. Si te envían una lista o invitación, el remitente dio tu dirección. No te suscribimos a publicidad ni guardamos tu correo con los nombres. El servicio de correo procesa la dirección y el enlace. Quien tenga acceso al buzón de prueba puede leer los mensajes. Para evitar abusos, contamos las solicitudes durante una hora con identificadores derivados del correo y la dirección IP.</p>
<p>Este navegador recuerda tu acceso y puede conservar tus nombres hasta que cierres sesión. Quien tenga tu enlace privado puede editar tu lista. Guardamos tus selecciones cifradas, su orden y tus ajustes hasta que borres la lista. En Mi lista puedes editar o descargar tus favoritos, cambiar los enlaces, desconectar a tu pareja o borrar la lista.</p>
<p>Las invitaciones caducan en siete días. Solo se ven las coincidencias, salvo que ambos acepten compartir las listas y posiciones en Comparar. Cualquiera puede retirar su permiso. Registramos cada decisión vigente y su fecha. El enlace de coincidencias solo muestra nombres en común. Si borras tu lista, se anula su acceso y tu pareja conserva sus nombres. No se pueden retirar los correos ni las copias ya enviados.</p>
HTML;

$fingerprint = static fn( WP_Post $post ): string => hash( 'sha256', wp_json_encode( array(
    $post->post_title, $post->post_name, $post->post_content, $post->post_status, $post->post_parent, $post->post_password,
) ) );
$errors = 0;
foreach ( get_sites( array( 'number' => 0, 'network_id' => get_current_network_id(), 'archived' => 0, 'deleted' => 0, 'spam' => 0 ) ) as $blog ) {
    $slug = trim( $blog->path, '/' );
    $slug = $legacy[ $slug ] ?? $slug;
    $main = is_main_site( $blog->blog_id, $blog->site_id );
    if ( ! $main && ! isset( $policies[ $slug ] ) ) {
        WP_CLI::warning( "No verified source for {$blog->path}. Skipped." );
        continue;
    }
    switch_to_blog( $blog->blog_id );
    try {
        $configured = (int) get_option( 'wp_page_for_privacy_policy' );
        $page = $configured ? get_post( $configured ) : null;
        $owned = $page && get_post_meta( $configured, '_msc_demo_policy_hash', true );
        if ( $owned && get_post_meta( $configured, '_msc_demo_policy_hash', true ) !== $fingerprint( $page ) ) {
            WP_CLI::warning( "{$blog->path} Kept edited policy #$configured." );
            continue;
        }
        if ( ! $owned && $page && 'publish' === $page->post_status ) {
            WP_CLI::log( "{$blog->path} Kept configured policy #$configured." );
            continue;
        }
        $es = 'mamaslatinas' === $slug;
        $title = $es ? 'Política de privacidad' : 'Privacy Policy';
        $source = '';
        $path = 'demo-privacy';
        $html = $main_notice;
        if ( ! $main ) {
            $source = $policies[ $slug ]['source'];
            $path = basename( wp_parse_url( $source, PHP_URL_PATH ) );
            $html = $es ? $names_es : ( in_array( $slug, array( 'cafemom', 'momtastic' ), true ) ? $names_notice : '' );
            $label = $es ? 'Política de Evolve Media en inglés' : 'Original Evolve Media privacy policy';
            $html .= sprintf( '<p><a rel="noreferrer" href="%s">%s</a></p>', esc_url( $source ), esc_html( $label ) );
            $html .= '<div id="msc-policy" lang="en">' . implode( "\n", $policies[ $slug ]['body'] ) . '</div>';
        }
        $content = "<!-- wp:html -->\n" . wp_kses_post( $html ) . "\n<!-- /wp:html -->";
        if ( ! $owned || $page->post_content !== $content || $page->post_title !== $title ) {
            if ( ! $owned && get_page_by_path( $path ) ) {
                $path = 'demo-privacy-policy';
            }
            $id = wp_insert_post( wp_slash( array(
                'ID' => $owned ? $configured : 0, 'post_type' => 'page', 'post_status' => 'publish',
                'post_title' => $title, 'post_name' => $owned ? $page->post_name : $path,
                'post_content' => $content, 'comment_status' => 'closed', 'ping_status' => 'closed',
            ) ), true );
            if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
            update_post_meta( $id, '_msc_demo_policy_hash', $fingerprint( get_post( $id ) ) );
            update_post_meta( $id, '_msc_privacy_source', $source );
            update_option( 'wp_page_for_privacy_policy', $id );
        }
        $url = get_privacy_policy_url();
        if ( ! $url ) { throw new RuntimeException( 'No public policy URL.' ); }
        WP_CLI::log( $url );
    } catch ( Throwable $error ) {
        ++$errors;
        WP_CLI::warning( $blog->path . ' ' . $error->getMessage() );
    } finally {
        restore_current_blog();
    }
}
if ( $errors ) { WP_CLI::error( "Could not configure $errors privacy pages." ); }

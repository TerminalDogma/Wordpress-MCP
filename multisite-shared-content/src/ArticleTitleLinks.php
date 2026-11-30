<?php
namespace MSC;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

final class ArticleTitleLinks {
    private const INLINE = array( 'a', 'abbr', 'b', 'bdi', 'bdo', 'cite', 'dfn', 'del', 'em', 'i', 'ins', 'mark', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'wbr' );
    private const IGNORED = array( 'audio', 'button', 'canvas', 'code', 'form', 'iframe', 'math', 'nav', 'noscript', 'pre', 'script', 'select', 'style', 'svg', 'template', 'textarea', 'video' );
    private const PUNCTUATION = array(
        '‘' => "'", '’' => "'", '“' => '"', '”' => '"',
        '‐' => '-', '‑' => '-', '‒' => '-', '–' => '-', '—' => '-',
    );

    public static function title( string $text ): string {
        $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( preg_replace( '/[\p{Z}\s]+/u', ' ', strtr( $text, self::PUNCTUATION ) ) ?? '' );
    }

    public static function key( string $text ): string {
        return mb_strtolower( self::title( $text ), 'UTF-8' );
    }

    /**
     * Wrap the first mention of each title in the rendered article.
     *
     * The resolver receives a normalized title key and returns a public URL or an empty string.
     * Earlier pages participate in first-mention detection when an article is paginated.
     */
    public static function apply( string $html, array $titles, callable $url, array $earlier_pages = array() ): string {
        if ( ! $html || ! $titles || ! class_exists( DOMDocument::class ) ) { return $html; }
        $body = self::body( $html );
        if ( ! $body ) { return $html; }
        $runs = self::runs( $body );
        $text = self::key( implode( "\n", array_column( $runs, 'text' ) ) );
        $patterns = array();
        foreach ( $titles as $key => $title ) {
            if ( ! str_contains( $text, (string) $key ) ) { continue; }
            // A single-word title also needs matching capitalization to avoid linking ordinary words.
            $flags = str_contains( $title, ' ' ) ? 'iu' : 'u';
            $literal = strtr( preg_quote( $title, '~' ), array(
                ' ' => '[\p{Z}\s]+', "'" => "['‘’]", '"' => '["“”]', '\\-' => '[-‐‑‒–—]',
            ) );
            $patterns[ $key ] = '~(?<![\p{L}\p{M}\p{N}_])' . $literal . '(?![\p{L}\p{M}\p{N}_])~' . $flags;
        }
        if ( ! $patterns ) { return $html; }

        $seen = array();
        foreach ( $earlier_pages as $earlier ) {
            $previous = self::body( $earlier );
            if ( ! $previous ) { continue; }
            foreach ( self::runs( $previous ) as $run ) {
                foreach ( self::mentions( $run['text'], $patterns ) as $mention ) {
                    $seen[ $mention['key'] ] = true;
                }
            }
        }

        $changed = false;
        foreach ( $runs as $run ) {
            $edits = array();
            foreach ( self::mentions( $run['text'], $patterns ) as $mention ) {
                $key = $mention['key'];
                if ( isset( $seen[ $key ] ) ) { continue; }
                $seen[ $key ] = true;

                $span = self::span( $run['parts'], $mention['start'], $mention['end'] );
                if ( ! $span || ! ( $href = esc_url_raw( $url( $key ), array( 'http', 'https' ) ) ) ) { continue; }
                $edits[] = array( $span, $href );
            }
            // Split from right to left so the offsets in the unmodified text still apply.
            foreach ( array_reverse( $edits ) as list( $span, $href ) ) {
                self::wrap( $span, $href );
                $changed = true;
            }
        }
        if ( ! $changed ) { return $html; }

        $output = '';
        foreach ( $body->childNodes as $child ) { $output .= $body->ownerDocument->saveHTML( $child ); }
        return $output;
    }

    private static function body( string $html ): ?DOMElement {
        $doc = new DOMDocument();
        $loaded = $doc->loadHTML( '<!doctype html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
        return $loaded ? $doc->getElementsByTagName( 'body' )->item( 0 ) : null;
    }

    private static function runs( DOMElement $body ): array {
        $runs = array();
        $run = array( 'text' => '', 'parts' => array() );
        $flush = static function () use ( &$run, &$runs ): void {
            if ( '' === $run['text'] ) { return; }
            $runs[] = $run;
            $run = array( 'text' => '', 'parts' => array() );
        };
        $walk = static function ( DOMNode $node, bool $linked ) use ( &$walk, &$run, $flush ): void {
            if ( $node instanceof DOMText && XML_TEXT_NODE === $node->nodeType ) {
                $start = strlen( $run['text'] );
                $run['text'] .= $node->data;
                $run['parts'][] = array( 'start' => $start, 'end' => strlen( $run['text'] ), 'node' => $node, 'linked' => $linked );
                return;
            }
            if ( ! $node instanceof DOMElement ) { return; }
            $tag = strtolower( $node->tagName );
            if ( in_array( $tag, self::IGNORED, true ) || $node->hasAttribute( 'hidden' ) || 'true' === $node->getAttribute( 'aria-hidden' ) || preg_match( '/(?:^|\s)(?:screen-reader-text|sr-only)(?:\s|$)/', $node->getAttribute( 'class' ) ) ) {
                $flush();
                return;
            }
            $inline = in_array( $tag, self::INLINE, true ) && ( 'a' !== $tag || '' !== $node->textContent );
            if ( ! $inline ) { $flush(); }
            foreach ( $node->childNodes as $child ) { $walk( $child, $linked || 'a' === $tag ); }
            if ( ! $inline ) { $flush(); }
        };
        $walk( $body, false );
        return $runs;
    }

    private static function mentions( string $text, array $patterns ): array {
        $matches = array();
        foreach ( $patterns as $key => $pattern ) {
            if ( ! preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE ) ) { continue; }
            foreach ( $found[0] as list( $word, $start ) ) {
                $matches[] = array( 'key' => $key, 'start' => $start, 'end' => $start + strlen( $word ) );
            }
        }
        usort( $matches, static fn( $a, $b ) => ( $a['start'] <=> $b['start'] ) ?: ( $b['end'] <=> $a['end'] ) );

        // Longer titles win when they start at the same point as a shorter one.
        $end = -1;
        return array_filter( $matches, static function ( $match ) use ( &$end ): bool {
            if ( $match['start'] < $end ) { return false; }
            $end = $match['end'];
            return true;
        } );
    }

    private static function span( array $parts, int $start, int $end ): ?array {
        $first = $last = null;
        foreach ( $parts as $part ) {
            if ( $part['end'] <= $start || $part['start'] >= $end ) { continue; }
            if ( $part['linked'] ) { return null; }
            $first ??= $part;
            $last = $part;
        }
        return $first && $last ? array(
            $first['node'], mb_strlen( substr( $first['node']->data, 0, $start - $first['start'] ), 'UTF-8' ),
            $last['node'], mb_strlen( substr( $last['node']->data, 0, $end - $last['start'] ), 'UTF-8' ),
        ) : null;
    }

    private static function wrap( array $span, string $url ): void {
        [ $first, $start, $last, $end ] = $span;
        $after = $last->splitText( $end );
        $first = $start ? $first->splitText( $start ) : $first;
        $end_ancestors = array();
        for ( $node = $after->parentNode; $node; $node = $node->parentNode ) { $end_ancestors[] = $node; }
        $parent = $first->parentNode;
        while ( ! in_array( $parent, $end_ancestors, true ) ) { $parent = $parent->parentNode; }

        $left = self::raise_boundary( $first, $parent );
        $right = self::raise_boundary( $after, $parent );
        $link = $parent->ownerDocument->createElement( 'a' );
        $link->setAttribute( 'href', $url );
        $link->setAttribute( 'class', 'msc-article-catalog-link' );
        $bold = $link->appendChild( $parent->ownerDocument->createElement( 'strong' ) );
        $parent->insertBefore( $link, $left );
        while ( ! $left->isSameNode( $right ) ) {
            $next = $left->nextSibling;
            $bold->appendChild( $left );
            $left = $next;
        }

        // Remove the empty end marker and any empty inline wrappers that were split after it.
        if ( '' === $after->data ) {
            $empty = $after;
            do {
                $ancestor = $empty->parentNode;
                $ancestor->removeChild( $empty );
                $empty = $ancestor;
            } while ( ! $empty->isSameNode( $parent ) && ! $empty->hasChildNodes() );
        }
    }

    private static function raise_boundary( DOMNode $node, DOMNode $parent ): DOMNode {
        while ( ! $node->parentNode->isSameNode( $parent ) ) {
            $inline = $node->parentNode;
            if ( $node->previousSibling ) {
                $before = $inline->cloneNode( false );
                $inline->parentNode->insertBefore( $before, $inline );
                while ( ! $inline->firstChild->isSameNode( $node ) ) { $before->appendChild( $inline->firstChild ); }
                if ( $inline instanceof DOMElement ) { $inline->removeAttribute( 'id' ); }
            }
            $node = $inline;
        }
        return $node;
    }
}

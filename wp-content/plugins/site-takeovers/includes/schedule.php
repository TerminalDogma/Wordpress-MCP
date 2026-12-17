<?php
namespace SiteTakeovers;

final class Schedule {
    public static function from_input( array $input, array $saved = array() ): array {
        $start = self::parse( $input['start'] ?? '', $saved['start'] ?? null );
        $end = self::parse( $input['end'] ?? '', $saved['end'] ?? null );
        if ( null !== $start && null !== $end && $start >= $end ) {
            throw new \InvalidArgumentException( 'The end must be later than the start.' );
        }
        return array( 'start' => $start, 'end' => $end );
    }

    private static function parse( $value, ?int $saved ): ?int {
        if ( '' === $value ) { return null; }
        // A saved timestamp identifies the exact instant even if its local display time repeats.
        if ( null !== $saved && self::format( $saved ) === $value ) { return $saved; }
        $format = 'Y-m-d\TH:i';
        $valid = is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value );
        $zone = wp_timezone();
        $date = $valid ? \DateTimeImmutable::createFromFormat( '!' . $format, $value, $zone ) : false;
        if ( ! $date || $date->format( $format ) !== $value ) {
            throw new \InvalidArgumentException( 'Enter a valid date and time in the site timezone.' );
        }
        $timestamp = $date->getTimestamp();
        $wall_time = $timestamp + $date->getOffset();
        $transitions = $zone->getTransitions( $timestamp - DAY_IN_SECONDS, $timestamp + DAY_IN_SECONDS ) ?: array();
        for ( $i = 1; $i < count( $transitions ); ++$i ) {
            $transition = $transitions[ $i ];
            if ( $wall_time >= $transition['ts'] + $transition['offset'] && $wall_time < $transition['ts'] + $transitions[ $i - 1 ]['offset'] ) {
                throw new \InvalidArgumentException( 'This time occurs twice when the clocks go back. Choose a time outside the repeated interval.' );
            }
        }
        return $timestamp;
    }

    public static function format( ?int $timestamp, string $format = 'Y-m-d\TH:i' ): string {
        return null === $timestamp ? '' : wp_date( $format, $timestamp );
    }

    public static function state( array $window, int $now ): string {
        if ( isset( $window['end'] ) && $now >= $window['end'] ) { return 'Ended'; }
        if ( isset( $window['start'] ) && $now < $window['start'] ) { return 'Scheduled'; }
        return 'Running';
    }
}

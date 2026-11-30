<?php
namespace MSC;

final class DogBreeds {
    public const TYPE = 'msc_dog_breed';

    public const FACTS = array(
        'breed_group' => 'Breed group',
        'origin' => 'Origin',
        'size' => 'Size',
        'height' => 'Height',
        'weight' => 'Weight',
        'lifespan' => 'Life expectancy',
        'coat' => 'Coat and colors',
    );

    public const TRAITS = array(
        'adaptability' => 'Adaptability',
        'friendliness' => 'Friendliness',
        'shedding' => 'Shedding',
        'trainability' => 'Trainability',
        'exercise' => 'Exercise needs',
    );

    public const RATING_GROUPS = array(
        'adaptability' => array( 'Adaptability', array(
            'apartment_living' => 'Dog Breeds That Adapt Well to Apartment Living',
            'first_time_owners' => 'Dog Breeds for First Time Owners',
            'sensitivity' => 'Sensitivity Level',
            'time_alone' => 'Dog Breeds That Tolerate Being Alone',
            'cold_tolerance' => 'Dog Breeds That Tolerate Cold Weather',
            'heat_tolerance' => 'Dog Breeds That Tolerate Hot Weather',
        ) ),
        'health_grooming' => array( 'Health And Grooming Needs', array(
            'shedding' => 'Shedding in Dogs',
            'general_health' => 'General Health',
            'weight_gain' => 'Dog Breeds With High Potential for Weight Gain',
            'large_size' => 'Large Dog Breeds',
        ) ),
        'friendliness' => array( 'All-around friendliness', array(
            'kid_friendliness' => 'Kid-Friendly Dog Breeds',
            'dog_friendliness' => 'Dog Breeds That Get Along With Other Dogs',
        ) ),
        'trainability' => array( 'Trainability', array(
            'ease_of_training' => 'Easy to Train Dog Breeds',
            'intelligence' => 'Smartest Dog Breeds',
            'mouthiness' => 'Mouthiness in Dogs',
            'prey_drive' => 'Dog Breeds With High Prey Drive',
            'barking_howling' => 'Tendency To Bark Or Howl',
            'wanderlust' => 'Dog Breeds With High Wanderlust Potential',
        ) ),
        'exercise' => array( 'Exercise needs', array(
            'energy' => 'High Energy Level',
            'intensity' => 'High-Intensity Dog Breeds',
            'exercise_requirement' => 'Dog Exercise Needs',
            'playfulness' => 'Playful Dog Breeds',
        ) ),
    );

    public const SECTIONS = array(
        'breed_overview' => 'Detailed breed overview',
        'highlights' => 'Highlights',
        'appearance' => 'Physical features and coat',
        'history' => 'History',
        'breed_size' => 'Size by sex or variety',
        'temperament' => 'Temperament and family life',
        'training' => 'Exercise and training',
        'care' => 'Daily care',
        'grooming' => 'Coat color and grooming',
        'feeding' => 'Feeding',
        'health' => 'Health',
        'children_and_pets' => 'Children and other pets',
        'adoption' => 'Puppies and rescue groups',
        'breed_organizations' => 'Breed organizations',
    );

    public const LEGACY_SECTIONS = array( 'history', 'temperament', 'training', 'grooming', 'feeding', 'health', 'adoption' );

    public static function rating_fields(): array {
        $fields = array();
        foreach ( self::RATING_GROUPS as $key => list( $label, $traits ) ) {
            foreach ( array( $key => $label ) + $traits as $name => $name_label ) {
                $fields[ $name ] = array( 'type' => 'integer', 'label' => $name_label, 'min' => 1, 'max' => 5 );
            }
        }
        return $fields;
    }

    /** Read the original snapshot until an editor supplies an individual rating. */
    public static function with_rating_defaults( array $data ): array {
        $groups = array_column( (array) ( $data['breed_ratings'] ?? array() ), null, 'label' );
        foreach ( self::RATING_GROUPS as $key => list( $label, $traits ) ) {
            $group = $groups[ $label ] ?? array();
            if ( isset( $group['score'] ) ) { $data[ $key ] ??= $group['score']; }
            $scores = array_column( (array) ( $group['traits'] ?? array() ), 'score', 'label' );
            foreach ( $traits as $name => $trait_label ) {
                if ( isset( $scores[ $trait_label ] ) ) { $data[ $name ] ??= $scores[ $trait_label ]; }
            }
        }
        return $data;
    }

    public static function schema( array $common ): array {
        $common['content']['label'] = 'Breed overview';
        unset( $common['excerpt'] );
        $fields = $common;
        foreach ( self::FACTS as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'text', 'label' => $label );
        }
        $fields['breed_group'] = array( 'type' => 'select', 'label' => 'Breed group', 'options' => array( 'Herding', 'Hound', 'Non-Sporting', 'Sporting', 'Terrier', 'Toy', 'Working' ) );
        $fields['size'] = array( 'type' => 'select', 'label' => 'Size', 'options' => array( 'Small', 'Medium', 'Large', 'Giant' ) );
        $fields += self::rating_fields();
        $fields['quick_facts'] = array( 'type' => 'richtext', 'label' => 'Quick facts' );
        $fields['quick_facts_heading'] = array( 'type' => 'text', 'label' => 'Quick facts heading' );
        $fields['breed_group_display'] = array( 'type' => 'text', 'label' => 'Breed group name in Statistics' );
        $fields['breed_before_ratings'] = array( 'type' => 'richtext', 'label' => 'Additional breed facts' );
        $fields['breed_format'] = array( 'type' => 'select', 'label' => 'Profile layout', 'options' => array( 'classic', 'editorial' ) );
        $fields['breed_ratings'] = array( 'type' => 'json', 'hidden' => true );
        $fields['breed_headings'] = array( 'type' => 'json', 'hidden' => true );
        foreach ( self::SECTIONS as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'richtext', 'label' => $label );
        }
        // This citation is displayed as a link and never fetched by the server. Keep offline seeding independent of DNS.
        $fields['breed_reference'] = array( 'type' => 'text', 'label' => 'Breed reference URL' );

        return array(
            'label' => 'Dog Breeds',
            'slug' => 'dog-breeds',
            'archive' => true,
            'noindex' => true,
            'default_status' => 'draft',
            'fields' => $fields,
        );
    }
}

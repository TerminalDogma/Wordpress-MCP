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

    public static function schema( array $common ): array {
        $common['content']['label'] = 'Breed overview';
        unset( $common['excerpt'] );
        $fields = $common;
        foreach ( self::FACTS as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'text', 'label' => $label );
        }
        $fields['breed_group'] = array( 'type' => 'select', 'label' => 'Breed group', 'options' => array( 'Herding', 'Hound', 'Non-Sporting', 'Sporting', 'Terrier', 'Toy', 'Working' ) );
        $fields['size'] = array( 'type' => 'select', 'label' => 'Size', 'options' => array( 'Small', 'Medium', 'Large', 'Giant' ) );
        foreach ( self::TRAITS as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'integer', 'label' => $label, 'min' => 1, 'max' => 5, 'instructions' => 'Breed tendency, from 1 (low) to 5 (high).' );
        }
        $fields['health_grooming'] = array( 'type' => 'integer', 'label' => 'Health and grooming needs', 'min' => 1, 'max' => 5 );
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

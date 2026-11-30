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
        'history' => 'History and appearance',
        'temperament' => 'Temperament and family life',
        'training' => 'Exercise and training',
        'grooming' => 'Grooming and daily care',
        'feeding' => 'Feeding',
        'health' => 'Health',
        'adoption' => 'Finding a dog',
    );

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
            $fields[ $key ] = array( 'type' => 'integer', 'label' => $label, 'min' => 1, 'max' => 5, 'instructions' => 'Illustrative breed tendency, from 1 (low) to 5 (high).' );
        }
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

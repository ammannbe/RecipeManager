<?php

return [

    // The name in Swiss quotes, e.g. Zu «Zutaten» hinzufügen.
    'builder' => [

        'actions' => [

            'add' => [

                'label' => 'Zu «:label» hinzufügen',

                'modal' => [

                    'heading' => 'Zu «:label» hinzufügen',

                ],

            ],

            'add_between' => [

                'modal' => [

                    'heading' => 'Zu «:label» hinzufügen',

                ],

            ],

        ],

    ],

    'repeater' => [

        'actions' => [

            'add' => [
                'label' => 'Zu «:label» hinzufügen',
            ],

        ],

    ],

    // The German texts of Filament address the reader formally ("Sie"), this app says "du".
    'checkbox_list' => [

        'required_description' => 'Wähle mindestens eine Option aus.',

    ],

    'toggle_buttons' => [

        'required_description' => 'Wähle mindestens eine Option aus.',

    ],

    'select' => [

        'error_message' => 'Die Optionen konnten nicht geladen werden. Bitte versuche es erneut.',

        'placeholder' => 'Bitte wählen',

        'required_description' => 'Wähle eine Option aus.',

        'search_prompt' => 'Beginne mit der Eingabe, um zu suchen...',

    ],

];

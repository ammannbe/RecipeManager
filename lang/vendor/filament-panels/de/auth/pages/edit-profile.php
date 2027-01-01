<?php

return [
    'form' => [
        'current_password' => [
            'below_content' => 'Aus Sicherheitsgründen bestätige bitte dein Passwort, um fortzufahren.',
        ],
    ],
    'notifications' => [
        'email_change_verification_sent' => [
            'body' => 'Eine Anfrage zur Änderung deiner E-Mail-Adresse wurde an :email gesendet. Bitte überprüfe deine E-Mails, um die Änderung zu bestätigen.',
        ],
        'throttled' => [
            'title' => 'Zu viele Anfragen. Bitte versuche es in :seconds Sekunden erneut.',
            'body' => 'Bitte versuche es in :seconds Sekunden erneut.',
        ],
    ],
];

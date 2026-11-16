<?php

/*
| Messages de validation en français (loi 96). Seules les règles utilisées par l'application
| y figurent ; en ajouter une ici avant de l'utiliser.
*/

return [
    'accepted' => 'Vous devez accepter :attribute.',
    'after' => ':Attribute doit être postérieur au :date.',
    'after_or_equal' => ':Attribute doit être le :date ou après.',
    'before' => ':Attribute doit être antérieur au :date.',
    'boolean' => ':Attribute doit être vrai ou faux.',
    'confirmed' => 'La confirmation de :attribute ne correspond pas.',
    'date' => ':Attribute n\'est pas une date valide.',
    'different' => ':Attribute et :other doivent être différents.',
    'digits' => ':Attribute doit contenir :digits chiffres.',
    'email' => ':Attribute doit être une adresse courriel valide.',
    'exists' => ':Attribute sélectionné est invalide.',
    'file' => ':Attribute doit être un fichier.',
    'image' => ':Attribute doit être une image.',
    'in' => ':Attribute sélectionné est invalide.',
    'integer' => ':Attribute doit être un nombre entier.',
    'max' => [
        'file' => ':Attribute ne doit pas dépasser :max kilo-octets.',
        'numeric' => ':Attribute ne doit pas dépasser :max.',
        'string' => ':Attribute ne doit pas dépasser :max caractères.',
    ],
    'mimes' => ':Attribute doit être un fichier de type : :values.',
    'min' => [
        'file' => ':Attribute doit faire au moins :min kilo-octets.',
        'numeric' => ':Attribute doit être au moins :min.',
        'string' => ':Attribute doit contenir au moins :min caractères.',
    ],
    'numeric' => ':Attribute doit être un nombre.',
    'regex' => 'Le format de :attribute est invalide.',
    'required' => 'Le champ :attribute est obligatoire.',
    'same' => ':Attribute et :other doivent être identiques.',
    'string' => ':Attribute doit être du texte.',
    'unique' => 'Ce :attribute est déjà utilisé.',

    'attributes' => [
        'email' => 'courriel',
        'password' => 'mot de passe',
        'first_name' => 'prénom',
        'last_name' => 'nom',
        'phone' => 'téléphone',
        'postal_code' => 'code postal',
        'city' => 'ville',
        'address_line' => 'adresse',
    ],
];

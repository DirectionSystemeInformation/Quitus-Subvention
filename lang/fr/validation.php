<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Messages de validation
    |--------------------------------------------------------------------------
    |
    | Messages d'erreur par défaut utilisés par le validateur. Certaines règles
    | possèdent plusieurs variantes (taille d'un texte, d'un nombre, d'un
    | fichier ou d'une liste).
    |
    | Forme retenue : courte et sans alarme, « ce qui ne va pas : comment
    | corriger ». Les mêmes messages sont affichés avant l'envoi par
    | public/js/verification-formulaires.js. « :max_mo » donne une taille de
    | fichier en Mo (voir AppServiceProvider).
    |
    */

    'accepted' => 'Cochez « :attribute » pour continuer.',
    'accepted_if' => 'Le champ :attribute doit être accepté lorsque :other vaut :value.',
    'active_url' => 'Le champ :attribute doit être une URL valide.',
    'after' => '« :attribute » : choisissez une date postérieure à « :date ».',
    'after_or_equal' => '« :attribute » : choisissez une date égale ou postérieure à « :date ».',
    'alpha' => 'Le champ :attribute ne doit contenir que des lettres.',
    'alpha_dash' => '« :attribute » : utilisez seulement des lettres sans accent, des chiffres, - ou _ (sans espace).',
    'alpha_num' => 'Le champ :attribute ne doit contenir que des lettres et des chiffres.',
    'any_of' => 'Le champ :attribute est invalide.',
    'array' => '« :attribute » : valeur non reconnue, faites votre choix de nouveau.',
    'ascii' => 'Le champ :attribute ne doit contenir que des caractères alphanumériques et des symboles codés sur un octet.',
    'before' => '« :attribute » : choisissez une date antérieure à « :date ».',
    'before_or_equal' => '« :attribute » : choisissez une date égale ou antérieure à « :date ».',
    'between' => [
        'array' => '« :attribute » : choisissez entre :min et :max éléments.',
        'file' => '« :attribute » : le fichier doit peser entre :min et :max Ko.',
        'numeric' => '« :attribute » : saisissez un nombre entre :min et :max.',
        'string' => '« :attribute » : entre :min et :max caractères.',
    ],
    'boolean' => '« :attribute » : valeur non reconnue, faites votre choix de nouveau.',
    'can' => 'Le champ :attribute contient une valeur non autorisée.',
    'confirmed' => 'Les deux saisies de « :attribute » ne sont pas identiques : saisissez-les de nouveau.',
    'contains' => 'Le champ :attribute ne contient pas une valeur requise.',
    'current_password' => 'Mot de passe incorrect : saisissez celui que vous utilisez pour vous connecter.',
    'date' => '« :attribute » : date non reconnue, choisissez-la dans le calendrier.',
    'date_equals' => 'Le champ :attribute doit être une date égale à :date.',
    'date_format' => '« :attribute » : date non reconnue, choisissez-la dans le calendrier.',
    'decimal' => '« :attribute » : nombre de chiffres après la virgule non accepté (:decimal).',
    'declined' => 'Le champ :attribute doit être refusé.',
    'declined_if' => 'Le champ :attribute doit être refusé lorsque :other vaut :value.',
    'different' => 'Les champs :attribute et :other doivent être différents.',
    'digits' => 'Le champ :attribute doit contenir :digits chiffres.',
    'digits_between' => 'Le champ :attribute doit contenir entre :min et :max chiffres.',
    'dimensions' => 'Les dimensions de l’image :attribute sont invalides.',
    'distinct' => '« :attribute » : cette valeur apparaît deux fois, retirez le doublon.',
    'doesnt_contain' => 'Le champ :attribute ne doit contenir aucune des valeurs suivantes : :values.',
    'doesnt_end_with' => 'Le champ :attribute ne doit pas se terminer par l’une des valeurs suivantes : :values.',
    'doesnt_start_with' => 'Le champ :attribute ne doit pas commencer par l’une des valeurs suivantes : :values.',
    'email' => '« :attribute » incomplète : elle doit ressembler à nom@exemple.bf.',
    'encoding' => 'Le champ :attribute doit être encodé en :encoding.',
    'ends_with' => 'Le champ :attribute doit se terminer par l’une des valeurs suivantes : :values.',
    'enum' => '« :attribute » : choix non reconnu, sélectionnez-en un dans la liste.',
    'exists' => '« :attribute » : choix non reconnu, sélectionnez-en un dans la liste.',
    'extensions' => '« :attribute » : format non accepté, choisissez un fichier :values.',
    'file' => '« :attribute » : le fichier n’a pas pu être envoyé, sélectionnez-le de nouveau.',
    'filled' => 'Le champ :attribute doit avoir une valeur.',
    'gt' => [
        'array' => 'Le champ :attribute doit contenir plus de :value éléments.',
        'file' => 'Le fichier :attribute doit peser plus de :value Ko.',
        'numeric' => '« :attribute » : saisissez un nombre supérieur à :value.',
        'string' => 'Le champ :attribute doit contenir plus de :value caractères.',
    ],
    'gte' => [
        'array' => 'Le champ :attribute doit contenir au moins :value éléments.',
        'file' => 'Le fichier :attribute doit peser au moins :value Ko.',
        'numeric' => '« :attribute » : saisissez un nombre supérieur ou égal à :value.',
        'string' => 'Le champ :attribute doit contenir au moins :value caractères.',
    ],
    'hex_color' => 'Le champ :attribute doit être une couleur hexadécimale valide.',
    'image' => '« :attribute » : choisissez une image (JPG ou PNG).',
    'in' => '« :attribute » : choix non reconnu, sélectionnez-en un dans la liste.',
    'in_array' => 'Le champ :attribute doit exister dans :other.',
    'in_array_keys' => 'Le champ :attribute doit contenir au moins l’une des clés suivantes : :values.',
    'integer' => '« :attribute » : saisissez un nombre entier, sans virgule.',
    'ip' => 'Le champ :attribute doit être une adresse IP valide.',
    'ipv4' => 'Le champ :attribute doit être une adresse IPv4 valide.',
    'ipv6' => 'Le champ :attribute doit être une adresse IPv6 valide.',
    'json' => 'Le champ :attribute doit être une chaîne JSON valide.',
    'list' => 'Le champ :attribute doit être une liste.',
    'lowercase' => 'Le champ :attribute doit être en minuscules.',
    'lt' => [
        'array' => 'Le champ :attribute doit contenir moins de :value éléments.',
        'file' => 'Le fichier :attribute doit peser moins de :value Ko.',
        'numeric' => '« :attribute » : saisissez un nombre inférieur à :value.',
        'string' => 'Le champ :attribute doit contenir moins de :value caractères.',
    ],
    'lte' => [
        'array' => 'Le champ :attribute ne doit pas contenir plus de :value éléments.',
        'file' => 'Le fichier :attribute ne doit pas peser plus de :value Ko.',
        'numeric' => '« :attribute » : saisissez un nombre inférieur ou égal à :value.',
        'string' => 'Le champ :attribute ne doit pas contenir plus de :value caractères.',
    ],
    'mac_address' => 'Le champ :attribute doit être une adresse MAC valide.',
    'max' => [
        'array' => '« :attribute » : :max éléments au maximum.',
        'file' => '« :attribute » : fichier trop lourd (:max_mo maximum), réduisez-le.',
        'numeric' => '« :attribute » : saisissez un nombre inférieur ou égal à :max.',
        'string' => '« :attribute » : :max caractères au maximum, raccourcissez le texte.',
    ],
    'max_digits' => 'Le champ :attribute ne doit pas contenir plus de :max chiffres.',
    'mimes' => '« :attribute » : format non accepté, choisissez un fichier :values.',
    'mimetypes' => '« :attribute » : format non accepté, choisissez un fichier :values.',
    'min' => [
        'array' => '« :attribute » : choisissez au moins :min élément(s).',
        'file' => '« :attribute » : le fichier doit peser au moins :min Ko.',
        'numeric' => '« :attribute » : saisissez un nombre supérieur ou égal à :min.',
        'string' => '« :attribute » : au moins :min caractères.',
    ],
    'min_digits' => 'Le champ :attribute doit contenir au moins :min chiffres.',
    'missing' => 'Le champ :attribute doit être absent.',
    'missing_if' => 'Le champ :attribute doit être absent lorsque :other vaut :value.',
    'missing_unless' => 'Le champ :attribute doit être absent sauf si :other vaut :value.',
    'missing_with' => 'Le champ :attribute doit être absent lorsque :values est renseigné.',
    'missing_with_all' => 'Le champ :attribute doit être absent lorsque :values sont renseignés.',
    'multiple_of' => 'Le champ :attribute doit être un multiple de :value.',
    'not_in' => '« :attribute » : choix non accepté, sélectionnez-en un autre.',
    'not_regex' => '« :attribute » : format non reconnu, vérifiez la saisie.',
    'numeric' => '« :attribute » : saisissez un nombre (chiffres uniquement).',
    // Règle des mots de passe : messages courts qui disent quoi ajouter.
    'password' => [
        'letters' => 'Ajoutez au moins une lettre.',
        'mixed' => 'Ajoutez au moins une majuscule et une minuscule.',
        'numbers' => 'Ajoutez au moins un chiffre.',
        'symbols' => 'Ajoutez au moins un caractère spécial, par exemple ! @ # ou -.',
        'uncompromised' => 'Ce mot de passe est trop courant : choisissez-en un autre.',
    ],
    'present' => 'Le champ :attribute doit être présent.',
    'present_if' => 'Le champ :attribute doit être présent lorsque :other vaut :value.',
    'present_unless' => 'Le champ :attribute doit être présent sauf si :other vaut :value.',
    'present_with' => 'Le champ :attribute doit être présent lorsque :values est renseigné.',
    'present_with_all' => 'Le champ :attribute doit être présent lorsque :values sont renseignés.',
    'prohibited' => 'Le champ :attribute est interdit.',
    'prohibited_if' => 'Le champ :attribute est interdit lorsque :other vaut :value.',
    'prohibited_if_accepted' => 'Le champ :attribute est interdit lorsque :other est accepté.',
    'prohibited_if_declined' => 'Le champ :attribute est interdit lorsque :other est refusé.',
    'prohibited_unless' => 'Le champ :attribute est interdit sauf si :other fait partie de :values.',
    'prohibits' => 'Le champ :attribute interdit la présence de :other.',
    'regex' => '« :attribute » : format non reconnu, vérifiez la saisie.',
    'required' => 'Renseignez « :attribute ».',
    'required_array_keys' => 'Le champ :attribute doit contenir des entrées pour : :values.',
    'required_if' => 'Renseignez « :attribute ».',
    'required_if_accepted' => 'Renseignez « :attribute ».',
    'required_if_declined' => 'Renseignez « :attribute ».',
    'required_unless' => 'Renseignez « :attribute ».',
    'required_with' => 'Renseignez « :attribute ».',
    'required_with_all' => 'Renseignez « :attribute ».',
    'required_without' => 'Renseignez « :attribute ».',
    'required_without_all' => 'Renseignez « :attribute ».',
    'same' => '« :attribute » doit être identique à « :other ».',
    'size' => [
        'array' => 'Le champ :attribute doit contenir :size éléments.',
        'file' => 'Le fichier :attribute doit peser :size Ko.',
        'numeric' => 'Le champ :attribute doit être égal à :size.',
        'string' => 'Le champ :attribute doit contenir :size caractères.',
    ],
    'starts_with' => 'Le champ :attribute doit commencer par l’une des valeurs suivantes : :values.',
    'string' => '« :attribute » : valeur non reconnue, saisissez-la de nouveau.',
    'timezone' => 'Le champ :attribute doit être un fuseau horaire valide.',
    'unique' => '« :attribute » : cette valeur est déjà utilisée, choisissez-en une autre.',
    'uploaded' => '« :attribute » : l’envoi du fichier a échoué, réessayez avec un fichier plus léger.',
    'uppercase' => 'Le champ :attribute doit être en majuscules.',
    'url' => '« :attribute » : adresse web incomplète, elle doit commencer par https://.',
    'ulid' => 'Le champ :attribute doit être un ULID valide.',
    'uuid' => 'Le champ :attribute doit être un UUID valide.',

    /*
    |--------------------------------------------------------------------------
    | Messages personnalisés
    |--------------------------------------------------------------------------
    |
    | Messages propres à un couple « attribut.règle », sous la forme
    | 'attribut' => ['règle' => 'message'].
    |
    */

    'custom' => [
        'password' => [
            'required' => 'Saisissez le mot de passe.',
            'min' => 'Le mot de passe doit faire au moins :min caractères.',
            'confirmed' => 'Les deux mots de passe ne sont pas identiques : saisissez-les de nouveau.',
        ],
        'date_fin' => [
            'after_or_equal' => 'La date de fin ne peut pas précéder la date de début.',
        ],
        'date_naissance' => [
            'before' => 'La date de naissance doit être passée : vérifiez l’année.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Noms des attributs
    |--------------------------------------------------------------------------
    |
    | Remplace le nom technique d'un champ par un libellé lisible, par exemple
    | « adresse e-mail » au lieu de « email ». Les noms déclarés dans un
    | contrôleur via setAttributeNames() restent prioritaires.
    |
    */

    'attributes' => [
        // Authentification et comptes
        'identifiant' => 'identifiant',
        'email' => 'adresse e-mail',
        'password' => 'mot de passe',
        'password_confirmation' => 'confirmation du mot de passe',
        'current_password' => 'mot de passe actuel',
        'token' => 'jeton',
        'name' => 'nom',
        'role' => 'rôle',
        'status' => 'statut',

        // Fédérations
        'federation_name' => 'nom de la fédération',
        'arrete_numero' => 'numéro d’arrêté',
        'arrete_date' => 'date de l’arrêté',
        'arrete_fichier' => 'PDF de l’arrêté',
        'ids' => 'fédérations sélectionnées',
        'ids.*' => 'fédération sélectionnée',
        'rejection_reason' => 'motif du rejet',

        // Canevas et activités
        'code' => 'code',
        'label' => 'libellé',
        'year' => 'année',
        'annee' => 'année',
        'sous_axe_code' => 'sous-axe',
        'designation' => 'désignation',
        'montant' => 'montant',
        'contribution_partenaires' => 'contribution des partenaires',
        'date' => 'date',
        'date_debut' => 'date de début',
        'date_fin' => 'date de fin',
        'observations' => 'observations',
        'pieces' => 'pièces justificatives',
        'pieces.*' => 'pièce justificative',
        'action' => 'action',
        'confirm_submission' => 'confirmation de la soumission',
        'lignes' => 'activités',

        // Grille de pondération
        'points_max' => 'barème',
        'seuil_min' => 'seuil',
        'categorie' => 'catégorie',
        'paliers' => 'paliers',
        'paliers.*.code' => 'code du palier',
        'paliers.*.categorie' => 'catégorie du palier',
        'paliers.*.seuil_min' => 'seuil du palier',

        // Campagnes
        'annee_n1' => 'année du programme budgétisé',
        'scores' => 'notes',
        'scores.*' => 'notes de la fédération',
        'bareme' => 'barème de répartition',
        'bareme.*' => 'montant du barème',
        'overrides' => 'montants ajustés',
        'overrides.*' => 'montant ajusté',
        'montants' => 'montants arbitrés',
        'montants.*' => 'montant arbitré',
        'session_arbitrage_date' => 'date de la session d’arbitrage',

        // Filtres de recherche
        'q' => 'recherche',
        'statut' => 'statut',
        'type' => 'type',
        'justificatif' => 'justificatif',
        'federation' => 'fédération',
        'du' => 'date de début',
        'au' => 'date de fin',
        'periode' => 'période',

        // Avis, corrections et motifs
        'motif' => 'motif',
        'motif_rejet' => 'motif du rejet',
        'commentaires.*' => 'commentaire',
        'corrections.*.commentaire' => 'commentaire de correction',
        'jours' => 'délai',
        'ouvre_le' => 'ouverture',
        'ferme_le' => 'clôture',
        'expires_on' => 'date limite',
        'valeur' => 'valeur',

        // Grille de pondération (éléments ajoutés)
        'criteres.*.label' => 'libellé du critère',
        'criteres.*.points_max' => 'barème du critère',
        'nouveaux_criteres.*.*.label' => 'libellé du critère',
        'nouveaux_criteres.*.*.points_max' => 'barème du critère',
        'nouveaux_paliers.*.code' => 'code du palier',
        'nouveaux_paliers.*.categorie' => 'catégorie du palier',
        'nouveaux_paliers.*.seuil_min' => 'seuil du palier',
        'rubriques.*.label' => 'libellé de la rubrique',
        'nouvelles_rubriques.*.label' => 'libellé de la rubrique',
        'nouvelles_rubriques.*.criteres.*.label' => 'libellé du critère',
        'nouvelles_rubriques.*.criteres.*.points_max' => 'barème du critère',
        'regles.*.paliers.*.seuil' => 'seuil',
        'regles.*.paliers.*.points' => 'points',

        // Suivi des talents
        'nom' => 'nom',
        'prenoms' => 'prénoms',
        'date_naissance' => 'date de naissance',
        'lieu_naissance' => 'lieu de naissance',
        'genre' => 'genre',
        'nationalites' => 'nationalité',
        'region' => 'région',
        'telephone' => 'téléphone',
        'federation_id' => 'fédération',
        'talent_federation_id' => 'fédération',
        'discipline_id' => 'discipline',
        'specialite' => 'spécialité',
        'entraineur_id' => 'entraîneur',
        'statut_carriere' => 'statut de carrière',
        'haut_potentiel' => 'haut potentiel',
        'photo' => 'photo',
        'licence_numero' => 'numéro de licence',
        'licence_expiration' => 'expiration de la licence',
        'fonction' => 'fonction',
        'niveau' => 'niveau',
        'profil' => 'profil',
        'roles' => 'rôles',
        'roles.*' => 'rôle',
        'permissions' => 'permissions',
        'permissions.*' => 'permission',
        'copie_de' => 'rôle à copier',
        'user_id' => 'compte',
        'module' => 'module',
    ],

];

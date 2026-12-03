<?php

use Base\Ledger\Enum\AccountType as T;
use Base\Ledger\Enum\TaxKind as K;

/*
 * The plan comptable général (PCG) accounts a French trading or services
 * company (a SARL, an SAS at corporate tax) uses: capital and reserves,
 * fixed assets by category with their depreciation (28x) per category - as
 * the 2033-C reads them -, stocks (31, 37) and their variation (603x),
 * customers, suppliers, payroll (421, 431, 641, 645), the State (444
 * corporate tax, 44581 VAT instalments of the simplified regime, 44567 the
 * credit carried, 44574 the VAT on services awaiting payment), associates,
 * dividends (457), purchases (601-607), external charges (61-62, 622x the
 * fees a DAS2 lists), taxes (63511 CFE, 6354), sales (701-709),
 * financial and exceptional items, provisions (15, 29-59, 68x/78x) and the
 * corporate tax (695). Customers, suppliers and associates get their own
 * auxiliary accounts under 411, 401 and 455 (Parties).
 *
 * accounts: number => [label, type]
 * taxes: the French VAT codes, code => [label, rate in basis points, kind,
 * account, deductible account (a reverse charge's)] - V for sales of goods,
 * VS for services (VAT due on receipt: account 44574, Tax\France reads it
 * when the customer's invoice is paid), A for purchases, I for fixed
 * assets, EXO exempt, EXP exports, AIC an intra-EU acquisition.
 *
 * A book of a company at corporate tax: Tax\France's corporate tax forms
 * apply to a book whose chart holds 444 (this chart has it, `sci` not).
 */
return [
    'accounts' => [
        // Classe 1 - capitaux
        '101' => ['Capital social', T::EQUITY],
        '1013' => ['Capital souscrit - appelé, versé', T::EQUITY],
        '105' => ['Écarts de réévaluation', T::EQUITY],
        '1061' => ['Réserve légale', T::EQUITY],
        '1064' => ['Réserves réglementées', T::EQUITY],
        '1068' => ['Autres réserves', T::EQUITY],
        '110' => ['Report à nouveau (solde créditeur)', T::EQUITY],
        '119' => ['Report à nouveau (solde débiteur)', T::EQUITY],
        '120' => ['Résultat de l\'exercice (bénéfice)', T::EQUITY],
        '129' => ['Résultat de l\'exercice (perte)', T::EQUITY],
        '131' => ['Subventions d\'investissement', T::EQUITY],
        '145' => ['Amortissements dérogatoires', T::EQUITY],
        '151' => ['Provisions pour risques', T::LIABILITY],
        '158' => ['Autres provisions pour charges', T::LIABILITY],
        '164' => ['Emprunts auprès des établissements de crédit', T::LIABILITY],
        '1688' => ['Intérêts courus sur emprunts', T::LIABILITY],
        '165' => ['Dépôts et cautionnements reçus', T::LIABILITY],

        // Classe 2 - immobilisations, by the 2033-C's categories
        '201' => ['Frais d\'établissement', T::ASSET],
        '205' => ['Concessions, brevets, licences, logiciels', T::ASSET],
        '207' => ['Fonds commercial', T::ASSET],
        '211' => ['Terrains', T::ASSET],
        '213' => ['Constructions', T::ASSET],
        '215' => ['Installations techniques, matériel et outillage industriels', T::ASSET],
        '2181' => ['Installations générales, agencements, aménagements divers', T::ASSET],
        '2182' => ['Matériel de transport', T::ASSET],
        '2183' => ['Matériel de bureau et matériel informatique', T::ASSET],
        '2184' => ['Mobilier', T::ASSET],
        '231' => ['Immobilisations corporelles en cours', T::ASSET],
        '261' => ['Titres de participation', T::ASSET],
        '275' => ['Dépôts et cautionnements versés', T::ASSET],
        '2801' => ['Amortissements des frais d\'établissement', T::ASSET],
        '2805' => ['Amortissements des concessions, logiciels', T::ASSET],
        '2807' => ['Amortissements du fonds commercial', T::ASSET],
        '2813' => ['Amortissements des constructions', T::ASSET],
        '2815' => ['Amortissements des installations techniques, matériel et outillage', T::ASSET],
        '28181' => ['Amortissements des installations générales, agencements', T::ASSET],
        '28182' => ['Amortissements du matériel de transport', T::ASSET],
        '28183' => ['Amortissements du matériel de bureau et informatique', T::ASSET],
        '28184' => ['Amortissements du mobilier', T::ASSET],
        '2907' => ['Dépréciations du fonds commercial', T::ASSET],
        '296' => ['Dépréciations des participations', T::ASSET],

        // Classe 3 - stocks
        '31' => ['Matières premières et approvisionnements', T::ASSET],
        '37' => ['Stocks de marchandises', T::ASSET],
        '391' => ['Dépréciations des matières premières', T::ASSET],
        '397' => ['Dépréciations des stocks de marchandises', T::ASSET],

        // Classe 4 - tiers
        '401' => ['Fournisseurs', T::LIABILITY],
        '404' => ['Fournisseurs d\'immobilisations', T::LIABILITY],
        '408' => ['Fournisseurs - factures non parvenues', T::LIABILITY],
        '409' => ['Fournisseurs - avances et acomptes versés', T::ASSET],
        '411' => ['Clients', T::ASSET],
        '416' => ['Clients douteux ou litigieux', T::ASSET],
        '418' => ['Clients - produits non encore facturés', T::ASSET],
        '419' => ['Clients - avances et acomptes reçus', T::LIABILITY],
        '421' => ['Personnel - rémunérations dues', T::LIABILITY],
        '431' => ['Sécurité sociale', T::LIABILITY],
        '437' => ['Autres organismes sociaux', T::LIABILITY],
        '444' => ['État - impôt sur les bénéfices', T::LIABILITY],
        '4452' => ['TVA due intracommunautaire', T::LIABILITY],
        '44551' => ['TVA à décaisser', T::LIABILITY],
        '44562' => ['TVA déductible sur immobilisations', T::ASSET],
        '44566' => ['TVA déductible sur autres biens et services', T::ASSET],
        '44567' => ['Crédit de TVA à reporter', T::ASSET],
        '44571' => ['TVA collectée', T::LIABILITY],
        '44574' => ['TVA collectée en attente (prestations de services, due à l\'encaissement)', T::LIABILITY],
        '44581' => ['Acomptes de TVA - régime simplifié', T::ASSET],
        '44583' => ['Remboursement de taxes sur le chiffre d\'affaires demandé', T::ASSET],
        '447' => ['Autres impôts, taxes et versements assimilés', T::LIABILITY],
        '455' => ['Associés - comptes courants', T::LIABILITY],
        '457' => ['Associés - dividendes à payer', T::LIABILITY],
        '467' => ['Autres comptes débiteurs ou créditeurs', T::ASSET],
        '4711' => ['Opérations en attente de classement', T::ASSET],
        '486' => ['Charges constatées d\'avance', T::ASSET],
        '487' => ['Produits constatés d\'avance', T::LIABILITY],
        '491' => ['Dépréciations des comptes clients', T::ASSET],

        // Classe 5 - financiers
        '503' => ['Valeurs mobilières de placement', T::ASSET],
        '5112' => ['Paiements à encaisser (cartes)', T::ASSET],
        '512' => ['Banques', T::ASSET],
        '530' => ['Caisse', T::ASSET],
        '580' => ['Virements internes', T::ASSET],

        // Classe 6 - charges
        '601' => ['Achats de matières premières', T::EXPENSE],
        '6031' => ['Variation des stocks de matières premières', T::EXPENSE],
        '6037' => ['Variation des stocks de marchandises', T::EXPENSE],
        '6061' => ['Fournitures non stockables (eau, énergie)', T::EXPENSE],
        '6063' => ['Fournitures d\'entretien et de petit équipement', T::EXPENSE],
        '6064' => ['Fournitures administratives', T::EXPENSE],
        '607' => ['Achats de marchandises', T::EXPENSE],
        '611' => ['Sous-traitance générale', T::EXPENSE],
        '6132' => ['Locations immobilières', T::EXPENSE],
        '6135' => ['Locations mobilières', T::EXPENSE],
        '615' => ['Entretien et réparations', T::EXPENSE],
        '616' => ['Primes d\'assurance', T::EXPENSE],
        '618' => ['Documentation, séminaires', T::EXPENSE],
        '6221' => ['Commissions et courtages', T::EXPENSE],
        '6222' => ['Rétrocessions d\'honoraires', T::EXPENSE],
        '6226' => ['Honoraires', T::EXPENSE],
        '6227' => ['Frais d\'actes et de contentieux', T::EXPENSE],
        '623' => ['Publicité, publications', T::EXPENSE],
        '6251' => ['Voyages et déplacements', T::EXPENSE],
        '6257' => ['Réceptions', T::EXPENSE],
        '626' => ['Frais postaux et de télécommunications', T::EXPENSE],
        '627' => ['Services bancaires et assimilés', T::EXPENSE],
        '6311' => ['Taxe sur les salaires', T::EXPENSE],
        '6333' => ['Participation des employeurs à la formation professionnelle continue', T::EXPENSE],
        '63511' => ['Cotisation foncière des entreprises (CFE)', T::EXPENSE],
        '63514' => ['Cotisation sur la valeur ajoutée des entreprises (CVAE)', T::EXPENSE],
        '6354' => ['Droits d\'enregistrement et de timbre', T::EXPENSE],
        '637' => ['Autres impôts, taxes et versements assimilés', T::EXPENSE],
        '641' => ['Rémunérations du personnel', T::EXPENSE],
        '644' => ['Rémunération du travail de l\'exploitant (gérance)', T::EXPENSE],
        '645' => ['Charges de sécurité sociale et de prévoyance', T::EXPENSE],
        '647' => ['Autres charges sociales', T::EXPENSE],
        '651' => ['Redevances pour concessions, brevets, licences', T::EXPENSE],
        '654' => ['Pertes sur créances irrécouvrables', T::EXPENSE],
        '658' => ['Charges diverses de gestion courante', T::EXPENSE],
        '6611' => ['Intérêts des emprunts et dettes', T::EXPENSE],
        '6615' => ['Intérêts des comptes courants', T::EXPENSE],
        '666' => ['Pertes de change', T::EXPENSE],
        '671' => ['Charges exceptionnelles sur opérations de gestion', T::EXPENSE],
        '6712' => ['Pénalités, amendes fiscales et pénales', T::EXPENSE],
        '675' => ['Valeurs comptables des éléments d\'actif cédés', T::EXPENSE],
        '6811' => ['Dotations aux amortissements des immobilisations', T::EXPENSE],
        '6815' => ['Dotations aux provisions pour risques et charges d\'exploitation', T::EXPENSE],
        '6817' => ['Dotations aux dépréciations des actifs circulants', T::EXPENSE],
        '6872' => ['Dotations aux provisions réglementées (amortissements dérogatoires)', T::EXPENSE],
        '695' => ['Impôts sur les bénéfices', T::EXPENSE],

        // Classe 7 - produits
        '701' => ['Ventes de produits finis', T::INCOME],
        '706' => ['Prestations de services', T::INCOME],
        '707' => ['Ventes de marchandises', T::INCOME],
        '708' => ['Produits des activités annexes', T::INCOME],
        '709' => ['Rabais, remises et ristournes accordés', T::INCOME],
        '713' => ['Variation des stocks (en-cours, produits)', T::INCOME],
        '72' => ['Production immobilisée', T::INCOME],
        '74' => ['Subventions d\'exploitation', T::INCOME],
        '751' => ['Redevances pour concessions, brevets, licences', T::INCOME],
        '758' => ['Produits divers de gestion courante', T::INCOME],
        '761' => ['Produits de participations', T::INCOME],
        '768' => ['Autres produits financiers', T::INCOME],
        '771' => ['Produits exceptionnels sur opérations de gestion', T::INCOME],
        '775' => ['Produits des cessions d\'éléments d\'actif', T::INCOME],
        '781' => ['Reprises sur amortissements, dépréciations et provisions (exploitation)', T::INCOME],
        '787' => ['Reprises sur provisions (exceptionnelles)', T::INCOME],
        '791' => ['Transferts de charges d\'exploitation', T::INCOME],
        // Classe 8 - comptes spéciaux
        '890' => ['Bilan d\'ouverture', T::EQUITY],
    ],
    'journals' => [
        'BQ' => 'Banque',
        'VT' => 'Ventes',
        'AC' => 'Achats',
        'OD' => 'Opérations diverses',
        'PA' => 'Paie',
        'AN' => 'À-nouveaux',
    ],
    'taxes' => [
        'V20' => ['TVA collectée 20 % (livraisons de biens)', 2000, K::COLLECTED, '44571', null],
        'V10' => ['TVA collectée 10 % (livraisons de biens)', 1000, K::COLLECTED, '44571', null],
        'V55' => ['TVA collectée 5,5 % (livraisons de biens)', 550, K::COLLECTED, '44571', null],
        'VS20' => ['TVA collectée 20 % (prestations de services, due à l\'encaissement)', 2000, K::COLLECTED, '44574', null],
        'VS10' => ['TVA collectée 10 % (prestations de services, due à l\'encaissement)', 1000, K::COLLECTED, '44574', null],
        'A20' => ['TVA déductible 20 %', 2000, K::DEDUCTIBLE, '44566', null],
        'A10' => ['TVA déductible 10 %', 1000, K::DEDUCTIBLE, '44566', null],
        'A55' => ['TVA déductible 5,5 %', 550, K::DEDUCTIBLE, '44566', null],
        'I20' => ['TVA déductible sur immobilisations 20 %', 2000, K::DEDUCTIBLE_ASSETS, '44562', null],
        'EXO' => ['Exonéré', 0, K::EXEMPT, null, null],
        'AIC20' => ['Acquisition intracommunautaire 20 % (autoliquidée)', 2000, K::REVERSE_CHARGE, '4452', '44566'],
    ],
];

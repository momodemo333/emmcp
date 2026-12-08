# Journal des modifications

Versions antérieures à 1.11.0 : voir `CHANGELOG.md` (en anglais).

## [1.12.6] - 2026-12-08

### Sécurité
- **L'écran de consentement nomme l'hôte qui reçoit réellement
  l'autorisation.** dolibarr-mcp-oauth 1.4.0 lit chaque adresse de retour avec
  un seul analyseur strict, à l'inscription, à l'autorisation et pour l'hôte
  affiché. Les adresses que PHP et un navigateur pourraient lire différemment
  (antislash, utilisateur ou mot de passe, fragment, caractères de contrôle ou
  non ASCII, hôte encodé, port mal formé, hôte en majuscules) sont refusées, et
  l'adresse demandée à l'autorisation doit être exactement une adresse
  inscrite. Une application IA inscrite auparavant avec une telle adresse doit
  être reconnectée ; les inscriptions de Claude et ChatGPT ne sont pas
  concernées.
- **Le nom de l'application ne peut plus injecter de HTML dans l'écran de
  consentement.** Il est nettoyé à l'inscription (caractères imprimables, 100
  au plus), de nouveau à l'affichage pour les applications déjà inscrites, et
  n'est plus transmis à la fonction de traduction, dont les marqueurs
  pouvaient en transformer une partie en HTML actif. Même traitement pour la
  page Diagnostic.
- **La limite d'inscriptions par adresse utilise l'adresse de la connexion**,
  et non un en-tête `X-Forwarded-For` que n'importe qui peut fixer. Derrière
  un proxy inverse, indiquer les adresses du proxy dans la constante
  `EMMCP_OAUTH_TRUSTED_PROXIES` (Configuration > Divers) pour que
  l'en-tête soit pris en compte. La limite globale (200 par heure) reste le
  garde-fou de dernier recours.
- Les fichiers de développement d'une bibliothèque tierce embarquée
  (`codesniffer`) ne sont plus livrés dans le ZIP.

## [1.12.5] - 2026-12-07

### Sécurité
- Moteur embarqué dolibarr-mcp-server **2.9.0** : les outils ne peuvent plus
  écrire de fichier sur le serveur (l'enregistrement local de l'outil de
  téléchargement est coupé dans Dolibarr), les appels REST ne partent que vers
  cette instance Dolibarr (URL absolues et redirections vers un autre hôte
  refusées), et l'outil SQL refuse les formes MySQL 8 `TABLE` / `VALUES`. Plus
  de tables et de colonnes sont tenues hors de l'outil SQL (journaux MCP et de
  connexion, liens de partage publics, identifiants de suivi des tickets,
  colonnes ressemblant à des secrets).
- **L'écran de consentement indique où part l'autorisation** (l'hôte qui
  reçoit le code), avertit quand ce n'est pas un assistant IA connu, et signale
  une application inscrite depuis moins d'un jour.
- **Une nouvelle application IA ne peut s'inscrire qu'avec l'adresse de retour
  d'un assistant connu** (claude.ai, claude.com, chatgpt.com, chat.openai.com)
  ou du poste de l'utilisateur. D'autres hôtes s'ajoutent dans Configuration >
  Sécurité. Les applications déjà connectées ne sont pas touchées.
- **Nouveau droit « Utiliser emMCP »**, vérifié par le point d'accès MCP et au
  consentement. La mise à jour l'accorde une fois à tous les utilisateurs
  actifs, personne ne perd donc son accès ; l'administrateur peut ensuite le
  retirer utilisateur par utilisateur.
- **Le consentement ne crée une clé API REST** que pour les administrateurs et
  les utilisateurs autorisés à gérer leur clé API ou leur mot de passe, comme
  sur la fiche utilisateur (option dans Configuration > Sécurité pour
  l'autoriser à tous).
- L'inscription de nouvelles applications IA est limitée par adresse en plus
  de la limite globale (dolibarr-mcp-oauth 1.3.0, nouvelle colonne
  `registration_ip`).
- Les mots de passe, clés et jetons dans les arguments des appels MCP journalisés
  sont masqués ; les contenus de fichiers ne gardent que leur taille
  (dolibarr-mcp-audit 1.1.1).
- Révoquer un accès, purger le journal d'activité et effacer la dernière erreur
  du moteur passent désormais par un formulaire avec jeton de sécurité.
- `vendor/` n'est plus accessible par le web (Apache).
- dolibarr-mcp-sql 1.1.2 : même refus de `TABLE` / `VALUES` dans la passerelle
  SQL ; compte de base de données en lecture seule facultatif
  (`$dolibarr_mcp_sql_user`, `$dolibarr_mcp_sql_pass` dans conf.php).

## [1.12.4] - 2026-12-07

### Ajouté
- **L'IA peut générer le PDF d'une intervention** quand le module gratuit
  emapiext est installé (https://github.com/momodemo333/emapiext/releases/latest) :
  valider l'intervention, puis `dolibarr_documents_builddoc` avec
  `modulepart: "intervention"`. L'API REST de Dolibarr ne sait pas le faire
  seule. La même voie sert aux commandes et propositions fournisseurs, notes de
  frais, projets et tickets. Sans emapiext, l'IA explique comment l'obtenir, ou
  d'utiliser le bouton « Générer » de la fiche. Les PDF des factures,
  commandes, propositions, contrats et expéditions ne changent pas.
- Onglet Diagnostic : une ligne « Module emapiext » (installé avec sa version,
  ou absent, facultatif).
- Moteur embarqué : dolibarr-mcp-server 2.8.2.

## [1.12.3] - 2026-12-01

### Corrigé
- **Joindre un fichier (une photo…) à un tiers échouait** avec « Modulepart
  thirdparty not implemented yet », alors que `dolibarr_documents_upload`
  annonce les tiers : l'envoi de fichiers de l'API Dolibarr ne prévoit pas les
  tiers quand une référence est donnée (Dolibarr 18 à 22). Le fichier arrive
  désormais dans l'onglet « Fichiers joints » du tiers ; l'IA donne l'id du
  tiers ou son nom exact (un nom inconnu ou porté par plusieurs tiers est
  refusé, jamais deviné).
- **La validation d'une intervention échouait** avec « Invalid value specified
  for `notrigger` » si l'IA ne passait pas `notrigger`. `dolibarr_action`
  n'envoie plus de corps quand il n'a pas de données : interventions,
  propositions et contrats se valident directement.
- Moteur embarqué : dolibarr-mcp-server 2.8.1.

### Inchangé
- La génération du PDF d'une intervention n'est pas disponible : l'API REST de
  Dolibarr la refuse (« Generation not available for this modulepart ») et
  emMCP n'a pas d'outil pour cela. Les descriptions des outils le disent
  désormais, ainsi que le fait que valider ne génère pas le PDF (PDF de
  facture, commande, proposition, contrat, expédition :
  `dolibarr_documents_builddoc`).

## [1.12.2] - 2026-11-30

### Modifié
- **La vérification des mises à jour transmet désormais des statistiques
  anonymes** (version du module, de Dolibarr et de PHP, identifiant
  d'installation haché non réversible). Configuration > Modules > « Vérifier
  les mises à jour » appelle le même fichier de version qu'avant, avec ces
  paramètres en plus : ni URL, ni nom de société, ni e-mail, ni chemin, ni type
  de base. Le module ne fait aucun autre appel réseau et n'ajoute aucune tâche
  planifiée. L'installation est représentée par deux empreintes de 32
  caractères : l'une du secret de l'instance (`instance_unique_id`, qui ne
  quitte jamais le serveur ; à défaut, ses chemins), l'autre de ce secret et du
  nom d'hôte, pour distinguer une copie de son original.

## [1.12.1] - 2026-11-28

### Corrigé
- **Multicompany : la liste des modules actifs répétait chaque module autant de
  fois qu'il y a d'entités.** `dolibarr_environment` lisait toutes les
  constantes `MAIN_MODULE_*` de l'installation, quelle que soit leur entité :
  avec 9 entités, chaque module apparaissait 9 fois (signalé sur un Dolibarr
  19.0.4). La liste ne contient plus que les modules de l'entité de la
  connexion et ceux de toute l'installation, chacun une fois.

### Ajouté
- **Diagnostic : test de l'API REST.** « Lancer les vérifications » fait aussi
  l'appel que fait chaque outil MCP : une requête à l'API REST de Dolibarr, avec
  l'utilisateur qui regarde et dans l'entité où il se trouve (en-tête
  Multicompany compris), et affiche sa durée : OK, lente (5 s ou plus), sans
  réponse en 35 s, ou le refus. Les outils accordent 30 s par appel : une API
  lente ou muette ici est ce qui rend lentes ou muettes les lectures de l'IA,
  et désigne l'API de Dolibarr (ou une saturation de PHP-FPM) plutôt
  qu'emMCP ou le client IA.

### Notes
- Aucune modification de la base (version de schéma 1.12.1, rien à migrer).

## [1.12.0] - 2026-11-20

### Ajouté
- **Deux nouveaux outils pour donner à l'IA le relevé d'une carte de crédit ou
  d'un compte (PDF, CSV, photo) et lui faire créer les mouvements dans
  EMPayment**, à rapprocher ensuite dans les écrans CODA d'EMPayment. Proposés
  seulement si EMPayment 2.7.0 ou plus récent est activé dans l'entité de la
  connexion et que l'utilisateur peut consulter un relevé (EMPayment
  « Consulter les transactions CODA » et Banques « Lire ») ; l'import demande
  en plus « Importer des fichiers CODA » et Banques « Créer/modifier ».
  - `empayment_review_statement` est **en lecture seule** : lignes nouvelles,
    doublons, doublons probables, contrôle de solde, solde Dolibarr,
    avertissements, empreinte. `empayment_import_statement` écrit, exige
    l'empreinte de l'aperçu et ne s'appelle qu'après l'accord de l'utilisateur
    sur cet aperçu. Deux outils plutôt qu'un seul avec un drapeau : la demande
    d'autorisation du client pour l'outil qui écrit devient une vraie barrière
    humaine (un client peut laisser l'aperçu, en lecture seule, s'exécuter
    sans demander).
  - Paramètres du relevé communs aux deux ; schéma de ligne fermé (une clé
    inconnue comme `"type": "debit"` est refusée au lieu de transformer en
    silence un débit en crédit).
  - Consignes à l'IA, dans la description des outils : montrer l'aperçu avant
    d'importer ; ne jamais deviner le compte ; montants **et soldes** signés du
    point de vue du compte (sur une carte, un montant dû est négatif même
    imprimé positif ; en cas d'écart, essayer d'abord l'opposé des deux
    soldes, jamais l'opposé des lignes) ; `external_id` réservé à l'identifiant
    unique de la transaction chez l'émetteur, jamais un n° de ligne, un
    compteur du relevé ni un code d'autorisation ; un rejeu ne crée rien
    seulement si les lignes sont lues à l'identique, et les doublons probables
    sont presque toujours de vrais doublons : `accept_probable_duplicates`
    seulement après l'accord explicite de l'utilisateur, ligne par ligne (puis
    refaire l'aperçu avec ce champ, il fait partie de l'empreinte).
  - Chaque refus revient complet, avec la marche à suivre par code d'erreur :
    lignes fautives, `BALANCE_MISMATCH` (avec l'indice du serveur),
    `LINE_EXTERNAL_ID_CONFLICT` (retirer l'external_id, jamais changer date ou
    montant), `PROBABLE_DUPLICATES_UNCONFIRMED`, `LINE_FIELD_UNKNOWN` /
    `FIELD_UNKNOWN`, compte inconnu, aperçu périmé, et jamais de second import
    après un 503 ou une réponse perdue. Après un import qui a créé moins de
    lignes bancaires que de mouvements (`BANK_LINES_MISSING`), l'IA est invitée
    à prévenir l'utilisateur.
  - Passe par l'API REST d'EMPayment avec la clé API et l'entité de la session
    MCP (Multicompany compris). Derrière un proxy qui redirige http vers https,
    l'appel est refait une fois en https sur le même hôte.

### Notes
- Aucune modification de la base (version de schéma 1.12.0, rien à migrer).
  Sans EMPayment 2.7.0+, rien ne change.

## [1.11.0] - 2026-11-20

### Ajouté
- **Multicompany : l'IA peut travailler dans n'importe quelle entité à laquelle
  l'utilisateur a accès.** Entité choisie sur l'écran d'autorisation OAuth (ou
  fixée par l'URL de connecteur `mcp.php?entity=N`), liée aux jetons, accès
  vérifié à chaque requête, appels REST dans cette entité (en-tête
  `DOLAPIENTITY`). Accès accordés et journaux par entité ; ligne Multicompany
  dans le Diagnostic. L'accès SQL reste refusé sous Multicompany. Sans
  Multicompany, rien ne change.

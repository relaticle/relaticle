---
title: Appeler les outils MCP et filtrer
description: Tous les outils du MCP server de Relaticle, le langage de filtre de ses listes, ses ressources de schéma, son prompt CRM Overview et ses limites de débit.
order: 7
updated: "2026-12-25"
related: [docs/mcp/overview, docs/mcp/any-mcp-client, docs/rest-api/overview]
source: 79e93ba31b61
---

Le MCP server de Relaticle fournit {{ fact:mcp.tool_count }} outils pour les enregistrements, les séquences de suivi, les e-mails et les fichiers d'un espace de travail. Les outils de liste des entreprises, personnes, opportunités, tâches et notes renvoient jusqu'à 25 enregistrements par page et acceptent un `filter` JSON de 20 conditions au plus.

## Outils disponibles

Le serveur fournit {{ fact:mcp.tool_count }} outils. Ils couvrent le contexte du compte, la découverte entre entités, l'analyse de l'espace de travail, un CRUD complet sur cinq entités du CRM, la gestion des relations, les séquences de suivi, les téléversements de fichiers, la lecture des e-mails synchronisés, la gestion des brouillons d'e-mail, ainsi que l'envoi et la programmation d'e-mails. Une connexion sans accès à l'e-mail voit {{ fact:mcp.tool_count_without_email }} outils.

### Découverte entre entités

{{ fact:mcp.tools.discovery }}

### Compte

{{ fact:mcp.tools.account }}

### Intelligence de l'espace de travail

{{ fact:mcp.tools.workspace }}

### Entreprises

{{ fact:mcp.tools.companies }}

### Personnes

{{ fact:mcp.tools.people }}

### Opportunités

{{ fact:mcp.tools.opportunities }}

### Tâches

{{ fact:mcp.tools.tasks }}

### Notes

{{ fact:mcp.tools.notes }}

### Séquences

Une séquence est une liste ordonnée d'étapes, chacune précédée d'une attente : un e-mail, une tâche, une note ou une modification de la fiche. Un appel est une tâche dont le titre le dit. Une étape d'e-mail ou de tâche devient une tâche pour un membre de l'espace de travail, sauf si une étape d'e-mail est réglée pour s'exécuter sans personne. Une étape de note et une étape de modification écrivent dans la fiche de l'exécution sans personne. Aucun outil n'envoie, n'approuve ni ne relance un e-mail d'une séquence. La lecture exige l'accès en lecture. L'inscription exige en plus la création, la publication ou la mise à jour d'une inscription exige la mise à jour, et l'enregistrement d'un brouillon exige les trois. Dupliquer, archiver, restaurer ou supprimer exige ces trois accès et la suppression.

Un outil ne voit et ne modifie une séquence que dans la mesure où son utilisateur le peut dans l'application. Partager une séquence, ajouter des fichiers à un e-mail, inscrire plus de {{ fact:sequences.max_records }} enregistrements en un seul appel et exporter se font uniquement dans l'application.

{{ fact:mcp.tools.sequences }}

Sur Relaticle Cloud, ces outils demandent une offre payante. Sans elle, chaque appel renvoie une erreur qui l'indique.

Les outils d'écriture acceptent jusqu'à {{ fact:sequences.max_records }} enregistrements dans `records` et renvoient un résultat par enregistrement, dans l'ordre d'envoi. Un enregistrement refusé porte `error`. Lisez donc chaque résultat.

`list-sequences-tool` filtre par `status` (`draft`, `on`, `off` ou `archived`), `author_id` et `favorite`, et trie par `name`, `created_at`, `last_activity` ou `in_progress`. Il laisse de côté les séquences archivées, sauf si vous demandez cet état.

`manage-sequences-tool` accepte la commande `duplicated`, `archived`, `restored` ou `deleted`. Une copie est un nouveau brouillon avec les mêmes étapes, les mêmes réglages et la même description, sans personne, sans activation et sans autorisation de boîte mail. `archived` désactive la séquence. Les personnes qui s'y trouvent continuent, sauf si vous passez `stop_runs: true`. Demandez donc à l'utilisateur. `restored` la laisse désactivée. `deleted` ne fonctionne que pour une séquence qui n'a jamais été publiée.

Pour inscrire un enregistrement, appelez `preview-enrollment-tool` et passez chaque `record` renvoyé à `enroll-records-tool` avec un `request_id`. Chaque résultat porte une `disposition` : `started`, `pending`, `existing`, `review` ou `skip`. Seuls `started` et `pending` indiquent qu'une inscription existe. Les trois autres ne portent pas `error`. `request_id` est une clé d'idempotence, à l'inscription et dans `update-sequence-run-tool` : une répétition avec le même identifiant ne change rien et renvoie l'inscription dans son état actuel. Utilisez un nouvel identifiant à chaque nouvelle tentative, y compris après `review`.

Quand une personne a plusieurs adresses, l'aperçu indique `review` et les liste sous `addresses`. Passez celle que l'utilisateur choisit dans `address`, ou une chaîne vide pour aucune. `starts_on` fixe le jour à partir duquel la première étape est planifiée. `mailbox_id` fixe la boîte mail d'où partent les e-mails : une boîte de l'utilisateur lui-même, donnée par `list-email-accounts-tool`, qu'il a autorisée pour la séquence dans l'application. Sans lui, c'est la boîte mail par défaut du responsable de l'inscription qui envoie. Aucun outil ne peut utiliser ni demander la boîte mail d'un collègue.

`publish-sequence-tool` publie le brouillon enregistré et définit `accept_starts`. Pour activer ou désactiver les nouvelles inscriptions sans publier les modifications du brouillon, passez `publish: false` avec `accept_starts`.

Une étape d’e-mail peut contenir `subject` et `body`. Écrivez une variable sous la forme `{{recipient.first_name}}`, ou `{{recipient.first_name|there}}` pour utiliser un texte de remplacement quand la valeur est vide. `get-sequence-tool` liste toutes les variables de l’espace de travail dans `variables`. `preview-enrollment-tool` renvoie le texte rempli pour chaque fiche dans `messages`. Les valeurs sont remplies de nouveau quand une étape arrive à échéance. Un nombre, une date ou un choix affiché dans l’aperçu est protégé : s’il change après l’inscription, l’exécution signale `review_needed` avec un `hold`, et son responsable vérifie la nouvelle valeur dans l’application.

Une étape d’e-mail peut aussi contenir jusqu’à {{ fact:sequences.max_prompts }} textes que l’IA écrit pour chaque personne. Donnez à l’étape des `prompts`. Chacun prend un `id`, qui est un nouvel ULID, une `instruction` et une `length`, soit `sentence`, soit `paragraph`. Placez `{{ai.<id>}}` à l’endroit du `body` où le texte doit aller. Il est refusé dans le `subject` et n’accepte pas de valeur de remplacement. Omettez `prompts` pour garder les textes de l’étape. Un texte que le `body` ne nomme plus est supprimé. L’IA écrit chaque texte une seule fois, à l’échéance de l’étape, à partir des informations de la fiche. Un aperçu montre la consigne. Une personne lit le texte avant l’envoi de l’e-mail. Une étape dont le `mode` est `automatic` ne peut donc pas être publiée avec un tel texte. Sur Relaticle Cloud, chaque texte utilise 1 crédit IA par personne.

Trois réglages de `save-sequence-tool` concernent les e-mails d’une séquence. Avec `one_conversation`, actif au départ, chaque e-mail répond au précédent, avec « Re: » et le premier objet. `signature`, actif au départ, ajoute la signature par défaut de la boîte mail d’envoi. `unsubscribe` choisit le texte du lien de désinscription : `default`, `short`, `polite` ou `person`. La signature et le lien figurent sous les e-mails qui s’exécutent sans personne.

Une séquence peut terminer une exécution d’elle-même. `save-sequence-tool` accepte `exit_on_meeting` et `exit_stages`, et `get-sequence-tool` liste les étapes disponibles dans `exit_stage_options`. Une réponse dans une conversation liée à l’exécution la termine toujours. Un e-mail envoyé par Relaticle est lié de lui-même. Il en va de même d’un e-mail qu’une personne a envoyé à l’adresse de l’exécution depuis la boîte mail connectée de la personne assignée ou du responsable. Cet e-mail enregistre aussi l’étape d’e-mail ouverte comme faite. Une exécution terminée ainsi signale `replied`, `meeting_booked` ou `stage_reached`.

Quand un e-mail ou une réunion peut appartenir à une exécution, celle-ci se met en pause et signale `match_needed` avec un `match`. Son `reason` vaut `ambiguous`, `automatic`, `conversation`, `new_email` ou `report`. `new_email` signifie que la personne a écrit un nouvel e-mail au lieu de répondre. Pour une réponse ou une réunion, demandez à l’utilisateur si elle concernait l’exécution. `update-sequence-run-tool` accepte alors `contacted` pour oui, ce qui termine l’exécution, ou `resumed` pour non, et elle reprend là où elle en était. Un possible rejet d’e-mail est confirmé par le responsable dans l’application. Sans réponse, l’exécution se termine en `finished` après {{ fact:sequences.listen_days }} jours. Une réponse automatique en anglais qui donne une date de retour fixe plutôt `resumes_at` : l’exécution reprend d’elle-même le lendemain de cette date.

Une séquence peut proposer des enregistrements d’elle-même. `save-sequence-tool` accepte `trigger` : une entreprise, une personne ou une opportunité qui est créée, ou un champ à choix unique de l’une d’elles qui passe à une option. Il peut porter un `filter` et les interrupteurs `imports` et `mailbox`. Les modifications faites dans l’application, via l’API, via MCP et par l’assistant comptent toujours. Enregistrer ou publier un déclencheur n’active rien. Un propriétaire ou un administrateur l’active dans l’application pour chaque version publiée, et il ne propose jamais les enregistrements qui correspondaient déjà. `get-sequence-tool` renvoie son état sous `entry` (`none`, `off`, `review`, `automatic`, `fallback` ou `blocked`) et liste sous `entry.proposals` les enregistrements qui attendent une personne, chacun avec la raison de la correspondance. Un déclencheur est `blocked` quand aucune des personnes qui l’ont activé ne peut encore inscrire des enregistrements. Il ne propose alors rien tant qu’un propriétaire ou un administrateur ne l’active pas de nouveau dans l’application. Une proposition ne démarre rien. Pour en démarrer une, prévisualisez et inscrivez son enregistrement comme n’importe quel autre, ce qui répond à la proposition. Aucun outil n’active un déclencheur ni ne le règle pour démarrer seul.

Une étape d’e-mail peut être réglée pour s’exécuter sans personne. Donnez-lui le `mode` `draft`, qui prépare l’e-mail pour que son expéditeur le vérifie, ou `automatic`, qui l’envoie. Aucun outil ne peut l’autoriser. Après la publication, un propriétaire ou un administrateur vérifie et active la version dans l’application, et chaque responsable d’une inscription y autorise sa propre boîte. Tant que la version n’est pas active, `save-sequence-tool`, `publish-sequence-tool` et `get-sequence-tool` renvoient `automation`, une `automation_note` et une `review_url` à donner à l’utilisateur. Inscrire un enregistrement dans une telle version, ou reprendre son exécution, exige une connexion avec l’accès à l’envoi d’e-mails, et l’exécution reste liée à cette connexion. Une connexion peut faire les deux uniquement quand son propre utilisateur est le responsable de l’inscription, et une étape de ce type ne peut pas être réattribuée. Quand la version publiée crée uniquement des tâches alors qu’une version précédente reste activée pour des enregistrements en cours, `automation` vaut `earlier`.

Quand une étape de ce type arrive à échéance et que chaque vérification réussit, elle produit un seul e-mail, envoyé depuis la boîte mail choisie à l’inscription. Avec `draft`, l’exécution signale `approval_needed` jusqu’à ce que cet expéditeur approuve le message exact dans l’application. L’expéditeur peut d’abord y modifier le message, pour ce seul destinataire. Le résultat `skipped` n’envoie rien et continue avec l’étape suivante, sauf si l’étape est obligatoire. Avec `automatic`, ou après l’approbation, l’exécution signale `queued`. Elle n’avance que lorsque l’e-mail est enregistré comme envoyé, à compter du moment où il est réellement parti. `list-sequence-runs-tool` renvoie l’e-mail sous `delivery` : son `state` (`review`, `queued`, `sending`, `sent`, `failed`, `uncertain` ou `cancelled`), son `sender`, son `recipient` et l’`error` d’un envoi échoué. Mettre l’exécution en pause ou l’arrêter annule un e-mail encore en file d’attente, et jamais un e-mail déjà remis au fournisseur de messagerie. Quand une vérification échoue, rien n’est envoyé et l’exécution signale `automation_held` avec un `automation_hold`. Le motif `send_failed` signifie que le fournisseur de messagerie a refusé l’e-mail : le responsable corrige ce que nomme `delivery.error` et vérifie de nouveau dans l’application, et le même e-mail est mis en file d’attente pour la prochaine heure d’envoi. Le motif `uncertain` signifie que le fournisseur a pu accepter l’e-mail sans le confirmer. Il n’est jamais renvoyé de lui-même. Le responsable regarde dans le dossier des messages envoyés, puis le marque comme envoyé ou l’envoie de nouveau dans l’application.

Une étape de type `note` ajoute une note avec son `body` à la fiche de l'exécution. Une étape de type `update` définit ou efface des champs de cette fiche. Passez `entity` (`company`, `people` ou `opportunity`) et `changes`, qui accepte `name` et `custom_attributes`, où `null` efface une valeur. Les deux types s'exécutent au nom du propriétaire de l'inscription. La version publiée exige donc la même activation dans l'application. Ils n'ont besoin d'aucune boîte mail, et une connexion n'a pas besoin de l'accès d'envoi d'e-mails pour une version qui n'envoie aucun e-mail. Une étape de modification n'écrase jamais une valeur qui a changé après le début de l'exécution. L'exécution indique alors `automation_held` avec le motif `change_conflict`, et `change` liste chaque champ avec sa valeur à l'inscription, l'actuelle et la proposée. Seul le propriétaire de l'inscription confirme la modification, dans l'application. Le résultat `skipped` conserve la valeur actuelle.

`update-sequence-run-tool` accepte la commande `opted_out` quand un destinataire ne veut plus d’e-mails. Elle supprime des envois l’adresse de l’inscription pour tout l’espace de travail. Aucune étape d’e-mail qui s’exécute sans personne ne part plus vers cette adresse, dans aucune séquence, et un rappel devient toujours une tâche. L’inscription garde son état, et une inscription sans adresse refuse la commande. Un destinataire peut aussi se désabonner par le lien de l’e-mail, et un rebond définitif supprime l’adresse des envois. Une adresse désabonnée par le lien reste supprimée des envois. Un propriétaire ou un administrateur peut lever toute autre suppression, dans l’application. `list-sequence-runs-tool` signale `suppressed` pour une telle adresse. Une étape arrivée à échéance pour elle est retenue avec le motif `suppressed`, et `skipped` la passe sauf si l’étape est obligatoire. Une étape de ce type arrivée à échéance pour une inscription sans adresse est retenue avec le motif `address`, et `skipped` la passe de la même façon. `preview-enrollment-tool` indique `review` pour une adresse supprimée des envois quand la version a des étapes qui s’exécutent sans personne. Quand la version ne crée que des tâches, l’enregistrement démarre et porte un avis sous `notices`. Un rapport de remise qui ne dit pas clairement que l’adresse a échoué définitivement signale `match_needed`, comme une réponse incertaine.

Une étape d’e-mail peut attendre un moment avant de continuer. L’exécution signale alors `wait`. Un rappel ne signale que `ai_text` :

| `wait` | Ce que l’étape attend |
|---|---|
| `sync_stale` | Que la boîte mail qui envoie synchronise ses e-mails entrants, pour qu’une réponse puisse encore arrêter l’exécution |
| `signals` | Que les nouveaux e-mails entrants soient vérifiés pour y trouver des réponses |
| `pace` | Son tour. Les e-mails de séquence quittent une boîte mail à au moins {{ fact:sequences.gap_minutes }} minutes d’intervalle, pendant les heures d’envoi, les relances d’abord |
| `conversation` | Qu’Outlook rattache l’e-mail précédent auquel cet e-mail répond. Après un jour, il part comme nouvel e-mail |
| `outbox_full` | De la place dans la boîte d’envoi de l’expéditeur |
| `outbox` | Que la boîte d’envoi envoie l’e-mail en file d’attente |
| `ai_text` | Que l’IA écrive le texte pour cette personne. Cela prend quelques minutes |
| `approval` | Que l’expéditeur approuve l’e-mail dans l’application |

Toutes ces attentes se résolvent d’elles-mêmes, sauf `approval`. Quand des e-mails entrants peuvent manquer, l’étape est retenue avec un motif qui commence par `sync_`. `automation_hold.recovery` nomme alors ce que le propriétaire de la boîte fait dans l’application, et `preview-enrollment-tool` indique `review` pour ce propriétaire jusqu’à ce que ce soit fait.

Quand l’IA n’a pas pu écrire un texte, l’exécution signale `automation_held` avec le motif `ai_failed`, ou `ai_credits` quand l’espace de travail n’a plus de crédits IA. `automation_hold.recovery` vaut alors `retry_text`. Rien n’a été envoyé, et un texte échoué n’utilise aucun crédit. Le responsable vérifie de nouveau dans l’application, ou `skipped` passe l’étape sauf si elle est obligatoire.

`sequence-report-tool` renvoie les totaux d’une séquence sur les inscriptions que l’utilisateur peut voir. `from` et `to` sont le premier et le dernier jour, au format `YYYY-MM-DD`, et limitent le rapport aux inscriptions qui ont démarré entre les deux. Sans eux, le rapport couvre toute la durée de vie de la séquence. `statuses` compte chaque inscription une fois selon son état actuel : `waiting`, `review`, `paused`, `held`, `failed`, `active` ou `finished`. Les sept totalisent `runs` quel que soit le filtre, et `opened` compte les inscriptions que tous les filtres ouvrent ensemble. `events` compte les résultats enregistrés et indique combien d’inscriptions en contiennent un : `emails_sent`, `replies`, `contacts_made`, `meetings`, `opt_outs` et `bounces`. `exits` répartit les inscriptions terminées selon la raison de leur fin. `contacts_made` compte les fois où une personne a noté qu’elle a joint le destinataire, ce qui termine aussi l’exécution en `contacted`. Une fin n’est pas un succès. Chaque total porte `criteria`. Passez-les à `list-sequence-runs-tool` pour obtenir les inscriptions qu’il compte. Les inscriptions sans responsable figurent sous la valeur `none` de `owner`.

Le rapport renvoie aussi des taux, chacun sous la forme `count` sur `of`. Ils comptent des personnes : une personne avec plusieurs inscriptions compte une fois.

| Champ | Ce qu’il contient |
|---|---|
| `reply_rate` | Les personnes qui ont répondu, parmi celles qui ont reçu un e-mail. `null` tant qu’aucune boîte mail n’est connectée, car aucune réponse ne peut alors être trouvée. Ne le lisez jamais comme 0 % |
| `contact_rate` | Les personnes dont l’exécution s’est terminée en `contacted`, `replied` ou `meeting_booked`, parmi celles qui ont démarré |
| `steps` | Pour chaque étape, les personnes qui l’ont atteinte, les e-mails envoyés et le taux de réponse. Une réponse appartient au dernier e-mail envoyé avant elle |
| `owners` | Pour chaque responsable, les inscriptions et les deux taux |
| `weeks` | Les personnes qui ont démarré chaque semaine, désignée par son lundi, et combien d’entre elles ont répondu |
| `deleted` | Les inscriptions dont l’enregistrement a été supprimé, ou dont la personne l’a été. Aucun autre nombre ne les contient |

### E-mail

Ces outils n'apparaissent que pour une connexion à laquelle l'accès à l'e-mail a été accordé. Les outils de lecture montrent les e-mails synchronisés que leur utilisateur peut voir, au niveau de partage choisi par le propriétaire de la boîte mail, ainsi que ses propres brouillons et sa boîte d'envoi. Les outils de boîte mail, de brouillon, d'envoi et de boîte d'envoi travaillent sur les boîtes mail et les e-mails de l'utilisateur lui-même.

Les deux outils de lecture exigent l'accès en lecture. L'outil de boîte mail apparaît pour une connexion autorisée à rédiger des brouillons ou à envoyer, et les trois outils de brouillon pour une connexion autorisée à rédiger des brouillons. Les outils d'envoi, d'annulation, de reprogrammation et de nouvel essai exigent l'autorisation d'envoi et un rôle autorisé à envoyer via un assistant. Un envoi programmé ne part jamais avant le délai de retenue. Un e-mail part vers {{ fact:mcp.email_max_recipients }} destinataires au plus au total, tous champs À, Cc et Cci confondus. Un utilisateur peut avoir jusqu'à {{ fact:mcp.email_max_due }} e-mails d'assistant prévus dans les prochaines 24 heures. Les e-mails programmés plus tard ne comptent pas dans cette limite.

Un e-mail en file d'attente reste lié à la connexion qui l'y a mis. Il n'est pas envoyé si cette connexion est révoquée, supprimée ou expirée à l'heure de son envoi. Il en va de même si le rôle de son utilisateur n'autorise plus l'envoi via un assistant. Il attend alors dans la boîte d'envoi sous **Échoués** avec la raison.

{{ fact:mcp.tools.email }}

### Fichiers

{{ fact:mcp.tools.files }}

Les téléversements restent en attente pendant 24 heures. Le fichier est réclamé dès qu'un enregistrement dont le corps d'éditeur enrichi l'intègre est sauvegardé. Les fichiers non réclamés sont purgés.

## Lister et écrire des enregistrements

Les outils de liste des entités acceptent `filter`, `sort`, `include`, `fields`, `compact_links`, `per_page` (15 par défaut, 25 au maximum) et `page`. `sort` est un objet avec `field` et `direction` (`asc` ou `desc`). `include` désigne des enregistrements liés ou des décomptes de relations. Une relation multiple renvoie au plus 10 enregistrements par élément, les plus récents d'abord, et `relationship_meta` en donne le total. Un outil de liste refuse tout autre argument. Pour trouver des enregistrements par des mots dans toutes les entités, utilisez l'outil `search`.

Pour raccourcir la liste, passez `"fields": ["name", "custom_attributes.amount"]`. Vous gardez les identifiants, les URL et les décomptes demandés. Un montant absent vaut `null`. Avec `compact_links` à `true`, les enregistrements liés affichent leur identifiant et leur nom, et les opportunités aussi leur étape. Omettez ces deux options pour obtenir tous les détails.

`sort` accepte un champ natif ou un attribut personnalisé qui contient une seule valeur. Un champ qui contient une liste, comme l'e-mail, le téléphone, le lien ou les tags, ne peut pas être trié.

Les réponses de liste incluent `page`, `per_page`, `total`, `has_more` et `next_page`. Les outils de création et de modification acceptent `custom_attributes` sous forme de paires clé-valeur. Une écriture stocke un téléphone au format E.164, un domaine sous forme de simple hôte et une date et heure sous forme de son instant UTC. Une date sans heure écrite dans un attribut de type date et heure est stockée comme le début de ce jour dans le fuseau horaire de l'utilisateur du jeton. Une heure sans décalage est toujours lue comme UTC.

Un attribut de lien vers un enregistrement accepte une liste d'ID d'enregistrements, et la liste remplace tous les liens de l'attribut. Passez la liste complète. `[]` ou `null` retire tous les liens. Certains liens ne permettent à un enregistrement d'appartenir qu'à un seul autre enregistrement. Nommer un enregistrement déjà tenu par un autre échoue avec le nom de cet autre enregistrement. Pour le déplacer, passez `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filtrer les enregistrements

Transmettez `filter` à un outil de liste pour restreindre les enregistrements qu'il renvoie. Un filtre est un objet JSON. L'[API REST](/fr/developers/rest-api) et Rela, l'assistant IA intégré, lisent le même filtre.

Chaque clé d'un filtre est l'une des suivantes :

| Clé | Signification |
|---|---|
| `$and`, `$or`, `$not` | Logique |
| `$eq`, `$in`, `$contains` et les autres opérateurs | Un test sur le champ ou la relation qui les entoure |
| Un champ natif comme `name` ou `created_at` | Une condition sur l'une des colonnes propres à l'enregistrement |
| Une relation comme `company` ou `assignees` | Une condition sur des enregistrements liés |
| `custom_attributes` | Des conditions sur vos attributs personnalisés, indexées par code de champ |
| Un sous-champ comme `domain` | Une partie d'une valeur d'e-mail ou de lien |

Une clé qui commence par `$` est un mot-clé. Toute autre clé est un nom. Il n'existe aucune forme abrégée : `{"stage": "Won"}` est une erreur, tout comme un opérateur sans son `$`.

Les champs natifs et les relations se placent au niveau supérieur. Les attributs personnalisés se placent sous `custom_attributes`, si bien qu'un attribut personnalisé de code `name` n'entre jamais en collision avec le `name` natif.

### Champs natifs et relations

| Entité | Noms de filtre |
|---|---|
| Entreprises | Champs natifs `name`, `created_at`, `updated_at`, `creation_source`. Relations d'enregistrements `people`, `opportunities`. Relations de membres `creator`, `accountOwner`. |
| Personnes | Champs natifs `name`, `created_at`, `updated_at`, `creation_source`. Relation d'enregistrement `company`. Relation de membre `creator`. |
| Opportunités | Champs natifs `name`, `created_at`, `updated_at`, `creation_source`, `stale_days`, `is_open`. Relations d'enregistrements `company`, `contact`, `tasks`, `notes`. Relation de membre `creator`. |
| Tâches | Champs natifs `title`, `created_at`, `updated_at`, `creation_source`, `assigned_to_me`, `is_open`, `company_history`. Relations d'enregistrements `companies`, `people`, `opportunities`. Relations de membres `creator`, `assignees`. |
| Notes | Champs natifs `title`, `created_at`, `updated_at`, `creation_source`, `company_history`. Relations d'enregistrements `companies`, `people`, `opportunities`. Relation de membre `creator`. |

`is_open` accepte `{"$eq": true}` ou `{"$eq": false}`. Les enregistrements sans étape ou sans statut comptent comme ouverts. Pour filtrer les opportunités avec `is_open`, marquez une étape comme gagnée.

Pour les opportunités ouvertes sans tâche ouverte, utilisez `{"is_open":{"$eq":true},"$not":{"tasks":{"is_open":{"$eq":true}}}}`. Passez le même `filter` à `aggregate-opportunities-tool` pour obtenir les décomptes et les montants sur toutes les pages. Le résumé compte les opportunités ouvertes sans tâche ouverte et celles sans tâche ni note. Seuls les liens directs comptent.

Pour les tâches et les notes, `companies` cherche les liens directs. Utilisez `{"company_history":{"$in":["01J8Z4Y6T5Q2M9N3B7K1W0X8VD"]}}` avec un identifiant d'entreprise pour inclure ses personnes et ses opportunités. Chaque résultat apparaît une fois avec ses liens directs.

`name` et `title` acceptent les opérateurs de texte. `created_at` et `updated_at` acceptent les opérateurs de date et d'heure. Un opérande de date est `YYYY-MM-DD` ou une date et heure ISO 8601 comme `2026-10-01T09:30:00Z`, et tout autre format est une erreur. Une date et heure avec décalage, comme `2026-10-01T13:00:00+05:00`, est lue comme le même instant en UTC. Une date sans heure couvre toute cette journée dans le fuseau horaire de l'utilisateur du jeton, que l'outil d'identité renvoie, sur ces champs et sur un attribut personnalisé de type date et heure. `creation_source` est un choix unique avec les valeurs `web`, `sample`, `import`, `api`, `mcp`, `chat`, `mailbox`, `system` et `sequence`. `stale_days` retient les opportunités par nombre de jours entiers sans activité, comme dans `{"$gte": 30}`. `assigned_to_me` accepte `{"$eq": true}`.

### Combiner des conditions

- Les clés d'un même objet se combinent avec AND.
- `$or` accepte une liste d'objets de condition et renvoie les enregistrements qui correspondent à l'un d'eux.
- `$and` accepte aussi une liste. Utilisez-le quand un seul objet exigerait deux clés `$or`.
- `$not` accepte un seul objet de condition. Il renvoie tous les enregistrements que cet objet ne renvoie pas, y compris ceux dont le champ est vide.
- Une liste `$and` ou `$or` vide, un objet `$not` vide et un nœud de relation vide sont des erreurs. Un filtre vide signifie aucun filtre.

### Filtrer à travers une relation

Un nœud de relation contient la même grammaire de filtre, appliquée aux enregistrements liés. Les noms qu'il contient appartiennent à l'entité liée.

- Les relations d'enregistrements acceptent `$in`, `$not_in` (ID d'enregistrements) et `$is_empty`, ou des conditions sur l'enregistrement lié.
- Les relations de membres acceptent `$in`, `$not_in` (ID de membres) et `$is_empty`. Les noms et les e-mails des membres ne sont pas filtrables. Une personne qui a quitté l'espace de travail ne compte plus comme membre, donc un enregistrement qu'elle a créé correspond à `{"creator": {"$is_empty": true}}`.
- Une relation vers plusieurs enregistrements correspond quand au moins un enregistrement lié correspond. Toutes les conditions d'un même nœud de relation s'appliquent au même enregistrement lié. Pour trouver les enregistrements sans aucun lien, enveloppez le nœud dans `$not`.
- Les relations s'imbriquent sur 2 niveaux au plus, comme `company` puis `people`.

### Opérateurs par type de champ

Les champs natifs acceptent les opérateurs du type de champ auquel ils correspondent. `$is_empty` accepte `true` ou `false`.

| Type de champ | Opérateurs |
|---|---|
| Choix unique (liste déroulante, statut, boutons radio, boutons à bascule), `creation_source` | `$eq`, `$in`, `$not_in`, `$is_empty` |
| Choix multiple (sélection multiple, liste de cases à cocher), tags | `$has_any`, `$has_none`, `$is_empty` |
| Enregistrement, relation | `$has_any`, `$has_none`, `$contains`, `$is_empty` |
| E-mail, téléphone, lien, domaine | `$has_any`, `$has_none`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Texte | `$eq`, `$in`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Nombre, devise, date, date et heure | `$eq`, `$gt`, `$gte`, `$lt`, `$lte`, `$is_empty` |
| Case à cocher, interrupteur | `$eq`, `$is_empty` |

Les champs e-mail et lien acceptent aussi un sous-champ `domain` avec `$in` et `$not_in`. Il compare le domaine de chaque valeur, donc `{"domain": {"$in": ["canva.com"]}}` trouve toutes les adresses de `canva.com`. Un domaine est un simple hôte. Un chemin, un utilisateur ou un port est une erreur.

Les champs texte long, texte enrichi et couleur n'acceptent aucun filtre. Les anciens champs chiffrés ou les champs inactifs non plus.

### Comment les valeurs correspondent

- Les valeurs de choix acceptent le libellé de l'option ou son ID. Un libellé inconnu renvoie une erreur qui liste les libellés valides. Un libellé ambigu demande l'ID de l'option.
- Les valeurs d'e-mail et de lien correspondent quelle que soit la casse. Un lien correspond aussi avec ou sans son schéma, donc `acme.com/team` trouve `https://acme.com/team`.
- Les valeurs de domaine correspondent sous forme de simple hôte ou d'URL complète, avec ou sans `www.`, donc `https://www.acme.com/about` trouve `acme.com`.
- Les valeurs de téléphone correspondent quel que soit le format. Un opérande de téléphone exige un indicatif de pays, comme `+1 415 555 0100`. Un opérande sans indicatif renvoie l'erreur `phone_number needs a country code, for example +1 415 555 0100.`
- Les tags correspondent à la valeur stockée exacte.
- Un champ d'enregistrement ou de relation accepte les ID des enregistrements auxquels il est lié. `$contains` sur ce champ correspond à une partie du nom d'un enregistrement lié.
- `$contains`, `$starts_with` et `$ends_with` ignorent la casse. Sur un champ qui contient plusieurs valeurs, ils correspondent quand une valeur correspond. Ils comparent l'opérande tel que saisi à la valeur telle que stockée. Un téléphone est stocké sous la forme `+14155550100`, avec un numéro de poste sous la forme `;ext=12` et sans espaces, donc `+1415` correspond et `+1 415` non. Un lien ne garde un schéma que si un schéma a été saisi, donc `https://acme` correspond à `https://acme.com/team` et `acme` non. Un domaine est stocké sous forme de simple hôte, sans schéma ni `www.`.
- Sur un champ texte, `$eq` et `$in` comparent la valeur entière, en tenant compte de la casse.
- `$not_in` et `$has_none` correspondent aussi aux enregistrements dont le champ est vide.
- Le lien d'un champ d'enregistrement vers un enregistrement supprimé compte comme aucun lien.

### Limites du filtre

Un filtre contient 20 conditions au plus, comptées comme chaque opérateur à n'importe quelle profondeur. Il imbrique `$and`, `$or` et `$not` sur 3 niveaux au plus et les relations sur 2 niveaux au plus. Une liste contient 100 valeurs au plus.

### Exemples

Les opportunités d'au moins 10 000 qui se trouvent à Proposal/Price Quote ou Negotiation/Review. La condition en dehors de `$or` se combine avec lui par AND.

```json
{
  "custom_attributes": {"amount": {"$gte": 10000}},
  "$or": [
    {"custom_attributes": {"stage": {"$eq": "Proposal/Price Quote"}}},
    {"custom_attributes": {"stage": {"$eq": "Negotiation/Review"}}}
  ]
}
```

Les opportunités d'entreprises dont l'interrupteur `icp` est activé. `company` est une relation, donc son nœud contient des conditions sur l'entreprise, y compris sur ses attributs personnalisés.

```json
{"company": {"custom_attributes": {"icp": {"$eq": true}}}}
```

Les personnes ayant une adresse e-mail sur un domaine. Cela fonctionne de la même façon pour un champ de lien.

```json
{"custom_attributes": {"emails": {"domain": {"$in": ["canva.com"]}}}}
```

Les libellés d'étape et les codes de champ appartiennent à votre espace de travail. Appelez `get-crm-schema-tool` pour lire les vôtres.

### Lire le vocabulaire de filtre

`get-crm-schema-tool` renvoie `filterable_fields` pour un type d'entité. Il contient trois parties :

- Chaque champ natif et chaque relation par son nom, avec son `type`, ses `operators` et un `example`. Les relations ajoutent l'`entity` liée. `creation_source` ajoute ses `values`. Les relations et les filtres calculés ajoutent un `operand` qui indique ce qu'ils acceptent.
- `types` associe chaque type d'attribut personnalisé présent dans votre espace de travail à ses `operators`, sa règle `matching`, sa règle `partial_matching` quand il en a une, et tout `sub_fields`. Un type dont vous saisissez librement les valeurs porte aussi un `example`, et un type de choix le porte sur le champ à la place.
- `custom_attributes` liste chaque attribut personnalisé filtrable par code, avec son `name` et son `type`. Un champ de choix porte aussi ses `options` et un `example` construit à partir d'elles.

### Erreurs de filtre

Un filtre invalide renvoie une erreur qui nomme la partie à corriger. Par exemple, un code d'attribut personnalisé inconnu renvoie `"stagee" is not a filterable custom attribute on opportunity. Available: amount, close_date, stage.` Un opérateur sans `$` renvoie `Operators start with $. Use $eq.`

Les noms à plat de l'ancien filtre n'existent plus. Dans `filter`, des clés comme `search`, `created_after`, `company_id` et `assignee_ids` renvoient une erreur qui nomme le remplaçant, par exemple `company_id was replaced. Use company (or companies) with $in.` Les mêmes noms envoyés à côté de `filter` renvoient aussi cette erreur.

{#schema-resources}
## Ressources de schéma

Le serveur expose cinq ressources de schéma qui décrivent les champs de chaque entité, y compris les attributs personnalisés configurés dans votre espace de travail, ainsi qu'une ressource de synthèse :

| URI de la ressource | Description |
|---|---|
| `relaticle://schema/company` | Champs et attributs personnalisés des entreprises |
| `relaticle://schema/people` | Champs et attributs personnalisés des personnes |
| `relaticle://schema/opportunity` | Champs et attributs personnalisés des opportunités |
| `relaticle://schema/task` | Champs et attributs personnalisés des tâches |
| `relaticle://schema/note` | Champs et attributs personnalisés des notes |
| `relaticle://summary/crm` | Nombre d'enregistrements, pipeline par étape, opportunités ouvertes sans tâche ouverte ou sans tâche ni note, et statut des tâches |

La prise en charge des ressources varie selon le client MCP. Utilisez `get-crm-schema-tool` avant d'écrire un attribut personnalisé quand votre client n'expose pas les ressources automatiquement.

## Prompt CRM Overview

Le serveur inclut un prompt intégré, `crm-overview-prompt`. Il donne à l'agent un aperçu de l'espace de travail : le nombre d'enregistrements de chaque entité, ainsi que les entreprises et les personnes créées le plus récemment.

## Exemples de prompts

Une fois connecté, essayez ceux-ci dans votre assistant IA :

- « Liste toutes mes entreprises »
- « Crée une nouvelle entreprise nommée Acme Corp »
- « Montre-moi les personnes de l'entreprise X »
- « Crée une tâche pour relancer John la semaine prochaine »
- « Donne-moi une vue d'ensemble de mon CRM »
- « Remplace le nom de l'entreprise X par Y »
- « Supprime la tâche d'ID abc-123 »

## Dépannage

### Unauthorized ou erreur 401

Le jeton est incorrect, expiré ou supprimé, et le serveur répond `{"message":"Unauthenticated."}`. Créez-en un nouveau dans **Jetons d'accès**, depuis le menu de votre avatar, puis mettez à jour le client.

### Invalid ability provided

Il manque au jeton l'autorisation dont l'outil a besoin, comme **Supprimer** pour un outil de suppression. Ouvrez **Jetons d'accès** depuis le menu de votre avatar, cliquez sur **Modifier les autorisations** (l'icône de cadenas) sur la ligne du jeton, puis cochez-la.

### Aucune donnée renvoyée

Le MCP server limite toutes les données à l'espace de travail associé à votre jeton. Vérifiez que le jeton a été créé pour le bon espace de travail et que cet espace de travail contient des données.

### Connexion refusée

Vérifiez que le client pointe vers `{{ fact:mcp.url }}`.

### Les attributs personnalisés n'apparaissent pas

Les attributs personnalisés sont propres à chaque espace de travail. Si vous ne les voyez pas, vérifiez qu'ils sont configurés pour votre espace de travail dans **Paramètres > Attributs personnalisés**. Appelez ensuite `get-crm-schema-tool` pour le type d'entité.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Requêtes d'outils | {{ fact:mcp.limits }} par minute et par utilisateur authentifié. Sur Relaticle Cloud, les offres aux limites d'API plus élevées l'augmentent du même facteur |
| Points d'accès de connexion OAuth | 20 par minute et par adresse IP |
| Enregistrements par page | 25, et 15 quand `per_page` est omis |
| Taille du filtre | 20 conditions, 3 niveaux de logique, 2 niveaux de relations et 100 valeurs dans une liste |
| Attribut de lien vers un enregistrement | {{ fact:links.max_ids }} ID d'enregistrements dans une valeur |
| Destinataires d'un e-mail | {{ fact:mcp.email_max_recipients }} au total, champs À, Cc et Cci confondus |
| E-mails d'assistant prévus | {{ fact:mcp.email_max_due }} par utilisateur dans les prochaines 24 heures |
| Fichiers en attente | Supprimés après 24 heures si aucun enregistrement ne les réclame |
| Réunions | Non exposées |

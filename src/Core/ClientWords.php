<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The words of the professions whose spaces are client files (Trade): as TradeWords, whose LAWYER calls them matters.
 * SPACES is what they share; each profession adds its own examples, its watch and its first page.
 */
final class ClientWords
{
    /** A space is a client file: « un dossier client », never « un dossier » alone, which is a folder of the library. */
    private const SPACES = TradeWords::SIMPLE + [
        'Space' => ['Client file', 'Dossier client'],
        'Spaces' => ['Client files', 'Dossiers clients'],
        'New space' => ['New client file', 'Nouveau dossier client'],
        'New space here' => ['New client file here', 'Nouveau dossier client ici'],
        'Switch space' => ['Switch client file', 'Changer de dossier client'],
        'Open space' => ['Open client file', 'Ouvrir le dossier client'],
        'Edit this space…' => ['Edit this client file…', 'Modifier ce dossier client…'],
        'Import a space…' => ['Import a client file…', 'Importer un dossier client…'],
        'Space restored.' => ['Client file restored.', 'Dossier client restauré.'],
        'Space saved.' => ['Client file saved.', 'Dossier client enregistré.'],
        'This space is archived' => ['This client file is archived', 'Ce dossier client est archivé'],
        'Space archived: its conversation is kept.' => ['Client file archived: its conversation is kept.', 'Dossier client archivé : sa conversation est conservée.'],
        'Space deleted. Its documents are still in the library.' => [
            'Client file deleted. Its documents are still in the library.',
            'Dossier client supprimé. Ses documents sont toujours dans la bibliothèque.'],
        'Instructions for this space' => ['Instructions for this client file', 'Consignes pour ce dossier client'],
        'A separate conversation for one subject, with its own documents folder, instructions and notes. It doesn\'t see your other spaces unless you ask.' => [
            'A separate conversation for one client, with its own documents folder, instructions and notes. It doesn\'t see your other client files unless you ask.',
            'Une conversation à part pour un dossier client, avec ses documents, ses consignes et ses notes. Elle ne voit pas vos autres dossiers clients, sauf si vous le demandez.'],
        'What waits for you, in every space: approvals, agents’ questions, mail to deal with and unread notifications. Each one opens where it comes from.' => [
            'What waits for you, in every client file: approvals, emails to deal with and unread notifications.',
            'Ce qui vous attend, dans tous vos dossiers clients : validations, mails à traiter et notifications non lues.'],
        '+ New space' => ['+ New client file', '+ Nouveau dossier client'],
        'A space called "{a}" already exists.' => ['A client file called "{a}" already exists.', 'Un dossier client nommé « {a} » existe déjà.'],
        'All spaces' => ['All client files', 'Tous les dossiers clients'],
        'Answers in this space' => ['Answers in this client file', 'Réponses dans ce dossier client'],
        'arbitrate my tasks across spaces' => ['arbitrate my tasks across client files', 'arbitre mes tâches entre les dossiers clients'],
        'At this time (e.g. 18:00), a notification lists the tasks due tomorrow, per space. Empty = off.' => [
            'At this time (e.g. 18:00), a notification lists the tasks due tomorrow, per client file. Empty = off.',
            'À cette heure (ex. 18:00), une notification liste les tâches à échéance demain, par dossier client. Vide = désactivé.'],
        'Each space can have its own colour: the app takes it while you are in that space.' => [
            'Each client file can have its own colour: the app takes it while you are in that client file.',
            'Chaque dossier client peut avoir sa propre couleur : l’app la prend tant que vous y êtes.'],
        'Give the space a name.' => ['Give the client file a name.', 'Donnez un nom au dossier client.'],
        'Look at all my open tasks across spaces and propose an overall order (deadlines, dependencies, priorities, workload). Explain briefly, and set it only once I agree.' => [
            'Look at all my open tasks across client files and propose an overall order (deadlines, dependencies, priorities, workload). Explain briefly, and set it only once I agree.',
            'Examine toutes mes tâches ouvertes dans tous mes dossiers clients et propose un ordre global (échéances, dépendances, priorités, charge de travail). Explique brièvement, et ne l’applique qu’une fois que je suis d’accord.'],
        'moved to space {s}' => ['moved to client file {s}', 'déplacée dans le dossier client {s}'],
        'no space "{a}"' => ['no client file "{a}"', 'aucun dossier client « {a} »'],
        'no such space' => ['no such client file', 'dossier client introuvable'],
        'Only General can put tasks in another space.' => [
            'Only General can put tasks in another client file.',
            'Seul Général peut placer des tâches dans un autre dossier client.'],
        'Open the conversation of this folder\'s space' => [
            'Open the conversation of this folder\'s client file',
            'Ouvrir la discussion du dossier client auquel ces fichiers appartiennent'],
        'Space “{a}” created.' => ['Client file “{a}” created.', 'Dossier client « {a} » créé.'],
        'The task code {a} is already used by another space.' => [
            'The task code {a} is already used by another client file.',
            'Le code de tâche {a} est déjà utilisé par un autre dossier client.'],
        'The tasks board of each space.' => ['The tasks board of each client file.', 'Le tableau des tâches de chaque dossier client.'],
        'This space no longer exists.' => ['This client file no longer exists.', 'Ce dossier client n’existe plus.'],
        'What to do first, across your spaces. Drag, or use the arrows. The assistant in General can propose an order: ask it to arbitrate.' => [
            'What to do first, across your client files. Drag, or use the arrows. The assistant in General can propose an order: ask it to arbitrate.',
            'Quoi faire d’abord, dans tous vos dossiers clients. Faites glisser, ou utilisez les flèches. L’assistant de Général peut proposer un ordre : demandez-lui d’arbitrer.'],
        '{a} belongs to another space: only that space or General can change it.' => [
            '{a} belongs to another client file: only that client file or General can change it.',
            '{a} appartient à un autre dossier client : seul ce dossier client ou Général peut le modifier.'],
        '{a} new answer(s) in other spaces' => ['{a} new answer(s) in other client files', '{a} nouvelle(s) réponse(s) dans d’autres dossiers clients'],
        'What leaves your server, to whom, and what each space allows. Worked out from your actual settings; every request to the outside is logged (never its content).' => [
            'What leaves your server, to whom, and what each client file allows. Worked out from your actual settings; every request to the outside is logged (never its content).',
            'Ce qui quitte votre serveur, vers qui, et ce que chaque dossier client autorise. Calculé à partir de vos réglages réels ; chaque envoi vers l’extérieur est journalisé (jamais son contenu).'],
        'Queries only, never your documents. Blocked in Confidential spaces unless you approve it.' => [
            'Queries only, never your documents. Blocked in Confidential client files unless you approve it.',
            'Seulement les requêtes, jamais vos documents. Bloquée dans les dossiers clients confidentiels sauf si vous la validez.'],
        'A service outside: check its terms. Needs your approval in Confidential spaces.' => [
            'A service outside: check its terms. Needs your approval in Confidential client files.',
            'Un service extérieur : vérifiez ses conditions. Demande votre validation dans les dossiers clients confidentiels.'],
        'Last 7 days, per space' => ['Last 7 days, per client file', '7 derniers jours, par dossier client'],
        'Confidential space: a password of at least 10 characters is required, and the link ends within 30 days.' => [
            'Confidential client file: a password of at least 10 characters is required, and the link ends within 30 days.',
            'Dossier client confidentiel : mot de passe d’au moins 10 caractères obligatoire, et le lien expire sous 30 jours.'],
        'This belongs to a Confidential space: the password needs at least 10 characters.' => [
            'This belongs to a Confidential client file: the password needs at least 10 characters.',
            'Ceci appartient à un dossier client confidentiel : le mot de passe doit faire au moins 10 caractères.'],
        'This document is in a Secret space: nothing leaves the server.' => [
            'This document is in a Secret client file: nothing leaves the server.',
            'Ce document est dans un dossier client secret : rien ne sort du serveur.'],
        'Try it on a made-up example: its documents, its tasks, nothing real. You can take it away at any time.' => [
            'Try it on a made-up client file: its documents, its tasks, nothing real. You can take it away at any time.',
            'Essayez sur un dossier client fictif : ses documents, ses tâches, rien de réel. Vous pouvez le retirer à tout moment.'],
        'Open the demonstration' => ['Open the demonstration client file', 'Ouvrir le dossier client de démonstration'],
        'Take away the demonstration' => ['Take away the demonstration client file', 'Retirer le dossier client de démonstration'],
        'Secret space: nothing from it can be shared outside.' => [
            'Secret client file: nothing from it can be shared outside.',
            'Dossier client secret : rien ne peut en être partagé à l’extérieur.'],
        'Only "New message in General": the content stays in the app. Always so for Confidential and Secret spaces.' => [
            'Only "New message in General": the content stays in the app. Always so for Confidential and Secret client files.',
            'Seulement « Nouveau message dans Général » : le contenu reste dans l’app. Toujours le cas pour les dossiers clients confidentiels et secrets.'],
        'Web search: "{q}" (from a Confidential space)' => [
            'Web search: "{q}" (from a Confidential client file)',
            'Recherche web : « {q} » (depuis un dossier client confidentiel)'],
        'Open the web page {u} (from a Confidential space)' => [
            'Open the web page {u} (from a Confidential client file)',
            'Ouvrir la page web {u} (depuis un dossier client confidentiel)'],
        'Use the web browser ({a}) (from a Confidential space)' => [
            'Use the web browser ({a}) (from a Confidential client file)',
            'Utiliser le navigateur web ({a}) (depuis un dossier client confidentiel)'],
        'It is no longer in the spaces list; its conversation, notes and tasks are kept.' => [
            'It is no longer in the list of client files; its conversation, notes and tasks are kept.',
            'Il n’apparaît plus dans la liste des dossiers clients ; sa conversation, ses notes et ses tâches sont conservées.'],
        'space created' => ['client file created', 'dossier client créé'],
        'Move to space' => ['Move to client file', 'Déplacer vers le dossier client'],
        'Move to space…' => ['Move to client file…', 'Déplacer vers le dossier client…'],
        'Fold or unfold this space' => ['Fold or unfold this client file', 'Replier ou déplier ce dossier client'],
        'Download the package, then in the other assistant open the space menu → Import a space…. Once it is there, remove it here.' => [
            'Download the package, then in the other assistant open the client file menu → Import a client file…. Once it is there, remove it here.',
            'Téléchargez le paquet, puis dans l’autre assistant ouvrez le menu des dossiers clients → Importer un dossier client…. Une fois qu’il y est, retirez-le d’ici.'],
        'Move a space' => ['Move a client file', 'Déplacer un dossier client'],
        'Packing the space…' => ['Packing the client file…', 'Préparation du dossier client…'],
        'Space “{a}” imported: {b} messages, {c} tasks, {d} documents.' => [
            'Client file “{a}” imported: {b} messages, {c} tasks, {d} documents.',
            'Dossier client « {a} » importé : {b} messages, {c} tâches, {d} documents.'],
        'A job of this space is still running. Move it once the job has finished.' => [
            'A job of this client file is still running. Move it once the job has finished.',
            'Un travail de ce dossier client est encore en cours. Déplacez-le une fois le travail terminé.'],
        'A job of this space is still running.' => ['A job of this client file is still running.', 'Un travail de ce dossier client est encore en cours.'],
        'Show only the jobs of this space' => ['Show only the jobs of this client file', 'N’afficher que les travaux de ce dossier client'],
        'This is not a space package.' => ['This is not a client file\'s package.', 'Ce n’est pas le paquet d’un dossier client.'],
        'This is not a space package (.zip).' => ['This is not a client file\'s package (.zip).', 'Ce n’est pas le paquet d’un dossier client (.zip).'],
        'This space package is damaged.' => ['This client file\'s package is damaged.', 'Le paquet de ce dossier client est abîmé.'],
        'Opened without asking, also from Confidential spaces and routines (never from Secret ones). Subdomains included, e.g. lemonde.fr, gouv.fr.' => [
            'Opened without asking, also from Confidential client files and routines (never from Secret ones). Subdomains included, e.g. lemonde.fr, gouv.fr.',
            'Ouverts sans demander, y compris depuis les dossiers clients confidentiels et les routines (jamais depuis les dossiers clients secrets). Sous-domaines inclus, par ex. lemonde.fr, gouv.fr.'],
        'the tasks of this space' => ['the tasks of this client file', 'les tâches de ce dossier client'],
        'This space\'s open tasks by status and priority, and what is due soon.' => [
            'This client file\'s open tasks by status and priority, and what is due soon.',
            'Les tâches ouvertes de ce dossier client par statut et priorité, et ce qui arrive à échéance.'],
        'The request goes to the assistant in the conversation of this space; the file is made from its answer.' => [
            'The request goes to the assistant in the conversation of this client file; the file is made from its answer.',
            'La demande part à l’assistant dans la conversation de ce dossier client ; le fichier est créé à partir de sa réponse.'],
        'Never opened, whatever the space and even if you approve: the assistant is told the site is blocked. Subdomains included. A blocked site wins over a trusted one.' => [
            'Never opened, whatever the client file and even if you approve: the assistant is told the site is blocked. Subdomains included. A blocked site wins over a trusted one.',
            'Jamais ouverts, quel que soit le dossier client et même si vous validez : l’assistant est prévenu que le site est bloqué. Sous-domaines inclus. Un site bloqué l’emporte sur un site de confiance.'],
        'Request #{id} waits, in a space above Internal: open the app to read it.' => [
            'Request #{id} waits, in a client file above Internal: open the app to read it.',
            'La demande n° {id} attend, dans un dossier client au-dessus d’Interne : ouvrez l’app pour la lire.'],
        'This model may not read what is said at this level: spoken answers are refused. Talk to Talia from a space at a lower level, or pick a model allowed at this level.' => [
            'This AI may not read what is said at this level: spoken answers are refused. Talk to Talia from a client file at a lower level, or pick an AI allowed at this level.',
            'Cette IA n’a pas le droit de lire ce qui se dit à ce niveau : les réponses à la voix sont refusées. Parlez à Talia depuis un dossier client de niveau plus bas, ou choisissez une IA permise à ce niveau.'],
        'This folder is, or holds, a Secret space: it is not opened to anyone.' => [
            'This folder is, or holds, a Secret client file: it is not opened to anyone.',
            'Ce dossier est un dossier client secret, ou en contient un : il ne s’ouvre à personne.'],
        'This folder belongs to a Confidential space: choose an end date.' => [
            'This folder belongs to a Confidential client file: choose an end date.',
            'Ce dossier appartient à un dossier client confidentiel : choisissez une date de fin.'],
        'Spaces: {list}. Switch with "/space name".' => ['Client files: {list}. Switch with "/space name".', 'Dossiers clients : {list}. Pour changer : « /espace nom ».'],
        'No space called "{name}". Spaces: {list}.' => ['No client file called "{name}". Client files: {list}.', 'Aucun dossier client « {name} ». Dossiers clients : {list}.'],
        'Now in the space "{name}". "/space general" to come back.' => [
            'Now in the client file "{name}". "/space general" to come back.',
            'Vous êtes dans le dossier client « {name} ». « /espace general » pour revenir.'],
        '"{name}" is a Secret space: nothing of it leaves the server, so use it in the app.' => [
            '"{name}" is a Secret client file: nothing of it leaves the server, so use it in the app.',
            '« {name} » est un dossier client secret : rien n’en quitte le serveur, utilisez-le dans l’app.'],
        '"{name}" is a Confidential space: e-mail goes through mail servers and a sender is easy to forge, so use it in the app (or Signal).' => [
            '"{name}" is a Confidential client file: e-mail goes through mail servers and a sender is easy to forge, so use it in the app.',
            '« {name} » est un dossier client confidentiel : un e-mail passe par des serveurs de messagerie et un expéditeur est facile à imiter, utilisez-le dans l’app.'],
        '"{name}" is a Confidential space: Telegram can read the messages, so use it in the app (or Signal).' => [
            '"{name}" is a Confidential client file: Telegram can read the messages, so use it in the app.',
            '« {name} » est un dossier client confidentiel : Telegram peut lire les messages, utilisez-le dans l’app.'],
        'This is a Secret space: nothing may leave the server, and the assistant runs on a service outside. The library and tasks of this space still work; to chat here, use a model on this server (Settings → AI model).' => [
            'This is a Secret client file: nothing may leave the server, and the AI runs on a service outside. The library and tasks of this client file still work; to chat here, lower its level or ask whoever runs your assistant for an AI on the server.',
            'Ce dossier client est secret : rien ne doit quitter le serveur, et l’IA fonctionne avec un service extérieur. Ses documents et ses tâches fonctionnent toujours ; pour discuter ici, baissez son niveau, ou demandez à la personne qui gère votre assistant une IA installée sur le serveur.'],
        'This is a Confidential space: only a model under business terms (Claude API, OpenAI API, paid Gemini) may read its content, and the current one is not. Change the model in Settings → AI model, or the level of the space.' => [
            'This is a Confidential client file: only an AI under business terms may read its content, and the current one is not. Change the AI in Settings → AI, or the level of the client file.',
            'Ce dossier client est confidentiel : seule une IA sous contrat professionnel peut en lire le contenu, ce qui n’est pas le cas de l’IA actuelle. Changez d’IA dans Réglages → IA, ou le niveau du dossier client.'],
        'An app of a Secret space stays in this assistant.' => [
            'An app of a Secret client file stays in this assistant.',
            'Une app d’un dossier client Secret reste dans cet assistant.'],
        'One folder and its subfolders, for example /Talixio. Empty: the whole library (a Confidential or Secret space\'s folder always stays out).' => [
            'One folder and its subfolders, for example /Talixio. Empty: the whole library (a Confidential or Secret client file\'s folder always stays out).',
            'Un dossier et ses sous-dossiers, par exemple /Talixio. Vide : toute la bibliothèque (celui d\'un dossier client Confidentiel ou Secret reste toujours fermé).'],
        'Web search from Confidential spaces without asking' => [
            'Web search from Confidential client files without asking',
            'Recherche web depuis les dossiers clients Confidentiels sans demander'],
        'The search words go to your search service. Never from Secret spaces.' => [
            'The search words go to your search service. Never from Secret client files.',
            'Les mots recherchés partent vers votre service de recherche. Jamais depuis les dossiers clients Secrets.'],
        'Runs on this server, but may reach the internet. Needs your approval in Confidential spaces.' => [
            'Runs on this server, but may reach the internet. Needs your approval in Confidential client files.',
            'Fonctionne sur ce serveur, mais peut accéder à internet. Demande votre validation dans les dossiers clients Confidentiels.'],
        'Level of this space' => ['Level of this client file', 'Niveau de ce dossier client'],
        'Embeddings are shared by every space: set them in the global default' => [
            'Embeddings are shared by every client file: set them in the global default',
            'Les embeddings sont communs à tous les dossiers clients : choisissez-les dans le défaut global'],
        'space {n}' => ['client file {n}', 'dossier client {n}'],
        'Account saved. Choose it in a space\'s settings.' => [
            'Account saved. Choose it in a client file\'s settings.',
            'Compte enregistré. Choisissez-le dans les réglages d\'un dossier client.'],
        'Delete it? Its spaces go back to the main settings' => [
            'Delete it? Its client files go back to the main settings',
            'Le supprimer ? Ses dossiers clients reviennent aux réglages principaux'],
        'Space it reads' => ['Client file it reads', 'Dossier client qu\'elle lit'],
        'Off by default. Only the spaces you turn on reach the shared knowledge base.' => [
            'Off by default. Only the client files you turn on reach the shared knowledge base.',
            'Désactivé par défaut. Seuls les dossiers clients que vous activez accèdent à la base de connaissances partagée.'],
    ];

    public const WEALTH = self::SPACES + [
        'AI watch' => ['Tax and wealth watch', 'Veille fiscale et patrimoniale'],
        'Watch and draft' => ['Tax and wealth watch', 'Veille fiscale et patrimoniale'],
        'add a task: repaint the kitchen before December, about 2 days' => ['add a task: prepare the yearly review before January 15, about 2 hours', 'ajoute une tâche : préparer le bilan annuel avant le 15 janvier, environ 2 heures'],
        'Google Calendar or Outlook: follow the steps, fill in your app\'s ID and secret in the fields below, save, then press "Connect". Other calendars: iCal links to read, CalDAV to add events. Events are always added after your approval.' => [
            'Your client meetings, read by the assistant; it adds one only after your approval.',
            'Vos rendez-vous clients, lus par l’assistant ; il n’en ajoute un qu’avec votre accord.'],
        'The services the assistant uses for you: your mailbox, calendar, music and other tools.' => [
            'Your mailbox, your calendar and the legal databases.',
            'Votre boîte mail, votre agenda et les bases de droit.'],
        'I run on your server around the clock, remember what matters to you, and can message you first. Try one of these:' => [
            'I know your client files, your documents and your meetings, and I look up the tax rules with their sources. Where shall we start?',
            'Je connais vos dossiers clients, vos documents et vos rendez-vous, et je cherche les règles fiscales avec leurs sources. Par où commençons-nous ?'],
        'Follows topics for you (a newsletter, a market, a technology…) and writes the draft of the next issue in your library.' => [
            'Follows your subjects (taxation, transfers, retirement, regulation) and writes a note with its sources in your library.',
            'Suit vos sujets (fiscalité, transmission, retraite, réglementation) et rédige une note avec ses sources dans votre bibliothèque.'],
        'AI news that matters for small businesses: new models, tools, regulation…' => [
            'Life insurance and transfers: finance acts, tax authority guidance, notable rulings…',
            'Assurance-vie et transmission : lois de finances, doctrine fiscale, arrêts marquants…'],
        'Business owners, not technical' => ['The firm\'s advisers', 'Les conseillers du cabinet'],
        'A title, a 2-line intro, 5 items with a short comment and the link' => [
            'For each item: the text, its date, which clients it concerns, and the link',
            'Pour chaque nouveauté : le texte, sa date, les clients concernés, et le lien'],
        'Home, Client Alice, Health…' => ['Mr and Mrs Martin, Durand family…', 'M. et Mme Martin, famille Durand…'],
        '/Home (optional)' => ['/Martin (optional)', '/Martin (facultatif)'],
        'Turn on a template above, or just ask in the chat: « remind me tomorrow at 9 to call the bank », « every Friday at 5 pm, list my pending quotes ».' => [
            'Turn on a template above, or just ask in the chat: « remind me two days before each client meeting », « every Friday at 5 pm, list the deadlines of the coming week ».',
            'Activez un modèle ci-dessus, ou demandez simplement dans la discussion : « rappelle-moi chaque rendez-vous client deux jours avant », « chaque vendredi à 17 h, liste les échéances de la semaine à venir ».'],
        'When a request takes time (comparing offers, reading many documents, searching the web), the assistant hands it to a job and brings the report back to the chat. Try: « compare the five most used invoicing tools for small businesses ».' => [
            'When a request takes time (reading a whole file, looking up the rules), the assistant works on it in the background and brings the report back to the chat. Try: « gather the texts on the split ownership of a life insurance beneficiary clause ».',
            'Quand une demande prend du temps (lire tout un dossier, chercher les règles), l’assistant y travaille en arrière-plan et rapporte le compte rendu dans la discussion. Essayez : « rassemble les textes sur la clause bénéficiaire démembrée d’une assurance-vie ».'],
    ];

    public const ACCOUNTANT = self::SPACES + [
        'AI watch' => ['Tax and payroll watch', 'Veille fiscale et sociale'],
        'Watch and draft' => ['Tax and payroll watch', 'Veille fiscale et sociale'],
        'add a task: repaint the kitchen before December, about 2 days' => ['add a task: ask Martin SARL for its bank statements before January 15', 'ajoute une tâche : réclamer les relevés bancaires de Martin SARL avant le 15 janvier'],
        'Google Calendar or Outlook: follow the steps, fill in your app\'s ID and secret in the fields below, save, then press "Connect". Other calendars: iCal links to read, CalDAV to add events. Events are always added after your approval.' => [
            'Your meetings and filing dates, read by the assistant; it adds one only after your approval.',
            'Vos rendez-vous et vos dates de dépôt, lus par l’assistant ; il n’en ajoute un qu’avec votre accord.'],
        'The services the assistant uses for you: your mailbox, calendar, music and other tools.' => [
            'Your mailbox, your calendar and the legal databases.',
            'Votre boîte mail, votre agenda et les bases de droit.'],
        'I run on your server around the clock, remember what matters to you, and can message you first. Try one of these:' => [
            'I know your client files, the documents received and those still missing, and I prepare your reminders. Where shall we start?',
            'Je connais vos dossiers clients, les pièces reçues et celles qui manquent, et je prépare vos relances. Par où commençons-nous ?'],
        'Follows topics for you (a newsletter, a market, a technology…) and writes the draft of the next issue in your library.' => [
            'Follows your subjects (taxation, payroll, company law) and writes a note with its sources in your library.',
            'Suit vos sujets (fiscal, social, droit des sociétés) et rédige une note avec ses sources dans votre bibliothèque.'],
        'AI news that matters for small businesses: new models, tools, regulation…' => [
            'Small companies: VAT, electronic invoicing, payroll contributions, filing dates…',
            'Petites sociétés : TVA, facture électronique, cotisations sociales, dates de dépôt…'],
        'Business owners, not technical' => ['The firm\'s staff and its clients', 'Les collaborateurs du cabinet et ses clients'],
        'A title, a 2-line intro, 5 items with a short comment and the link' => [
            'For each item: the text, its date, what it changes for a small company, and the link',
            'Pour chaque nouveauté : le texte, sa date, ce qu’elle change pour une petite société, et le lien'],
        'Home, Client Alice, Health…' => ['Martin SARL, Durand bakery…', 'Martin SARL, Boulangerie Durand…'],
        '/Home (optional)' => ['/Martin SARL (optional)', '/Martin SARL (facultatif)'],
        'Turn on a template above, or just ask in the chat: « remind me tomorrow at 9 to call the bank », « every Friday at 5 pm, list my pending quotes ».' => [
            'Turn on a template above, or just ask in the chat: « remind me ten days before each VAT return », « every Monday at 9, list the documents still missing ».',
            'Activez un modèle ci-dessus, ou demandez simplement dans la discussion : « rappelle-moi chaque déclaration de TVA dix jours avant », « chaque lundi à 9 h, liste les pièces qui manquent encore ».'],
        'When a request takes time (comparing offers, reading many documents, searching the web), the assistant hands it to a job and brings the report back to the chat. Try: « compare the five most used invoicing tools for small businesses ».' => [
            'When a request takes time (reading a whole file, looking up the rules), the assistant works on it in the background and brings the report back to the chat. Try: « gather the texts on deducting VAT on a company car ».',
            'Quand une demande prend du temps (lire tout un dossier, chercher les règles), l’assistant y travaille en arrière-plan et rapporte le compte rendu dans la discussion. Essayez : « rassemble les textes sur la déduction de la TVA d’un véhicule de société ».'],
    ];
}

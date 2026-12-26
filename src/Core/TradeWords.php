<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The words of a profession (Trade): the interface's own texts, and the server's fixed sentences (I18n), said another way.
 * English text => [in English, in French]. A key is written exactly as in the code; {placeholders} stay the same.
 */
final class TradeWords
{
    public const LANGS = ['en' => 0, 'fr' => 1];

    /** What a profession with the simple display (Trade::TRADES, simple) says of the assistant itself: no machine, no model. */
    public const SIMPLE = [
        'No AI model is set up yet' => ['Your AI is not chosen yet', 'Votre IA n’est pas encore choisie'],
        'No AI model is set up yet, so I cannot answer. In Settings → AI model: choose an AI hosted in Europe, then paste the key its provider gives you.' => [
            'Your AI is not chosen yet, so I cannot answer. In Settings → AI: choose one hosted in Europe, then paste the key its provider gives you.',
            'Votre IA n’est pas encore choisie : je ne peux pas répondre. Dans Réglages → IA, choisissez-en une hébergée en Europe, puis collez la clé que son fournisseur vous donne.'],
        'People' => ['Clients and contacts', 'Clients et contacts'],
        'My organisation' => ['My firm', 'Mon cabinet'],
        'Name of your organisation' => ['Name of the firm', 'Nom du cabinet'],
        'Every 15 minutes: to answer / to do / to read / low priority (Mail page, morning briefing). Learns from your corrections; the fast model only when unsure.' => [
            'To answer, to do, to read, or can wait: on the Mail page and in the morning briefing. It learns when you move an email.',
            'À répondre, à faire, à lire, ou peut attendre : dans la page Mails et le briefing du matin. Il apprend quand vous déplacez un mail.'],
        'At this time (e.g. 09:00), a notification lists what newly hangs: objectives without news, emails to answer, tasks past their date, your gestures, requests, the agent team\'s open missions. Said once, again after a week. Empty = off. No model call.' => [
            'At this time (e.g. 09:00), a notification lists what is left hanging: emails to answer, tasks past their date, requests. Empty = off.',
            'À cette heure (par ex. 09:00), une notification liste ce qui traîne : mails à répondre, tâches en retard, demandes. Vide = désactivé.'],
        'Your own mailbox (e.g. first.last@example.com): reads without marking as read, writes drafts, sends only after your approval.' => [
            'The assistant sorts your emails and prepares your replies. Nothing leaves without your approval.',
            'L’assistant trie vos mails et prépare vos réponses. Rien ne part sans votre accord.'],
        'Tell me if my site goes down' => ['Every Friday at 5 pm, list the deadlines of the coming week', 'Chaque vendredi à 17 h, liste les échéances de la semaine à venir'],
        'Model' => ['AI', 'IA'],
        'Model and budget' => ['Your AI', 'Votre IA'],
        'The assistant\'s brain, and how much it may spend.' => [
            'The AI that reads your questions and documents. Choose one hosted in Europe.',
            'L’IA qui lit vos questions et vos documents. Choisissez-la hébergée en Europe.'],
        'Channels' => ['Notifications', 'Notifications'],
        'Where the assistant reaches you, and where you can write to it.' => ['How the assistant lets you know.', 'Comment l’assistant vous prévient.'],
    ];

    /** A space is a matter. */
    public const LAWYER = self::SIMPLE + [
        'AI watch' => ['Legal watch', 'Veille juridique'],
        'add a task: repaint the kitchen before December, about 2 days' => ['add a task: file the reply brief before January 15, about 2 days', 'ajoute une tâche : déposer les conclusions en réponse avant le 15 janvier, environ 2 jours'],
        'Space' => ['Matter', 'Affaire'],
        'Spaces' => ['Matters', 'Affaires'],
        'New space' => ['New matter', 'Nouvelle affaire'],
        'New space here' => ['New matter here', 'Nouvelle affaire ici'],
        'Switch space' => ['Switch matter', 'Changer d’affaire'],
        'Open space' => ['Open matter', 'Ouvrir l’affaire'],
        'Edit this space…' => ['Edit this matter…', 'Modifier cette affaire…'],
        'Import a space…' => ['Import a matter…', 'Importer une affaire…'],
        'Space restored.' => ['Matter restored.', 'Affaire restaurée.'],
        'Space saved.' => ['Matter saved.', 'Affaire enregistrée.'],
        'This space is archived' => ['This matter is archived', 'Cette affaire est archivée'],
        'Space archived: its conversation is kept.' => ['Matter archived: its conversation is kept.', 'Affaire archivée : sa conversation est conservée.'],
        'Space deleted. Its documents are still in the library.' => [
            'Matter deleted. Its documents are still in the library.',
            'Affaire supprimée. Ses documents sont toujours dans la bibliothèque.'],
        'Instructions for this space' => ['Instructions for this matter', 'Consignes pour cette affaire'],
        'A separate conversation for one subject, with its own documents folder, instructions and notes. It doesn\'t see your other spaces unless you ask.' => [
            'A separate conversation for one matter, with its own documents folder, instructions and notes. It doesn\'t see your other matters unless you ask.',
            'Une conversation à part pour une affaire, avec son dossier de documents, ses consignes et ses notes. Elle ne voit pas vos autres affaires, sauf si vous le demandez.'],
        'Google Calendar or Outlook: follow the steps, fill in your app\'s ID and secret in the fields below, save, then press "Connect". Other calendars: iCal links to read, CalDAV to add events. Events are always added after your approval.' => [
            'Your appointments and hearings, read by the assistant; it adds one only after your approval.',
            'Vos rendez-vous et vos audiences, lus par l’assistant ; il n’en ajoute un qu’avec votre accord.'],
        'What waits for you, in every space: approvals, agents’ questions, mail to deal with and unread notifications. Each one opens where it comes from.' => [
            'What waits for you, in every matter: approvals, emails to deal with and unread notifications.',
            'Ce qui vous attend, dans toutes vos affaires : validations, mails à traiter et notifications non lues.'],
        'The services the assistant uses for you: your mailbox, calendar, music and other tools.' => [
            'Your mailbox, your calendar and the legal databases.',
            'Votre boîte mail, votre agenda et les bases de droit.'],
        'I run on your server around the clock, remember what matters to you, and can message you first. Try one of these:' => [
            'I know your matters, your documents and your deadlines, and I look up the law with its sources. Where shall we start?',
            'Je connais vos affaires, vos documents et vos échéances, et je cherche le droit avec ses sources. Par où commençons-nous ?'],
        'Watch and draft' => ['Legal watch', 'Veille juridique'],
        'Follows topics for you (a newsletter, a market, a technology…) and writes the draft of the next issue in your library.' => [
            'Follows your areas of law (case law, statutes, reforms) and writes a note with its sources in your library.',
            'Suit vos domaines (jurisprudence, textes, réformes) et rédige une note avec ses sources dans votre bibliothèque.'],
        'AI news that matters for small businesses: new models, tools, regulation…' => [
            'Commercial leases: rulings of the Cour de cassation, reforms, notable appeal decisions…',
            'Baux commerciaux : arrêts de la Cour de cassation, réformes, décisions d’appel marquantes…'],
        'Business owners, not technical' => ['The firm\'s partners and associates', 'Les associés et collaborateurs du cabinet'],
        'A title, a 2-line intro, 5 items with a short comment and the link' => [
            'For each ruling: court, date, number, what it changes, and the link',
            'Pour chaque arrêt : juridiction, date, numéro, ce qu’il change, et le lien'],
        'Home, Client Alice, Health…' => ['Martin v. Durand, SCI des Lilas (lease)…', 'Martin c. Durand, SCI des Lilas (bail)…'],
        '/Home (optional)' => ['/Martin v. Durand (optional)', '/Martin c. Durand (facultatif)'],
        'Turn on a template above, or just ask in the chat: « remind me tomorrow at 9 to call the bank », « every Friday at 5 pm, list my pending quotes ».' => [
            'Turn on a template above, or just ask in the chat: « remind me two weeks before the hearing », « every Friday at 5 pm, list the deadlines of the coming week ».',
            'Activez un modèle ci-dessus, ou demandez simplement dans la discussion : « rappelle-moi l’audience deux semaines avant », « chaque vendredi à 17 h, liste les échéances de la semaine à venir ».'],
        'When a request takes time (comparing offers, reading many documents, searching the web), the assistant hands it to a job and brings the report back to the chat. Try: « compare the five most used invoicing tools for small businesses ».' => [
            'When a request takes time (reading a whole file, looking up case law), the assistant works on it in the background and brings the report back to the chat. Try: « find the rulings of the last three years on hidden defects in used cars ».',
            'Quand une demande prend du temps (lire tout un dossier, chercher la jurisprudence), l’assistant y travaille en arrière-plan et rapporte le compte rendu dans la discussion. Essayez : « trouve les arrêts des trois dernières années sur le vice caché d’une voiture d’occasion ».'],
        '+ New space' => ['+ New matter', '+ Nouvelle affaire'],
        'A space called "{a}" already exists.' => ['A matter called "{a}" already exists.', 'Une affaire nommée « {a} » existe déjà.'],
        'All spaces' => ['All matters', 'Toutes les affaires'],
        'Answers in this space' => ['Answers in this matter', 'Réponses dans cette affaire'],
        'arbitrate my tasks across spaces' => ['arbitrate my tasks across matters', 'arbitre mes tâches entre les affaires'],
        'At this time (e.g. 18:00), a notification lists the tasks due tomorrow, per space. Empty = off.' => [
            'At this time (e.g. 18:00), a notification lists the tasks due tomorrow, per matter. Empty = off.',
            'À cette heure (ex. 18:00), une notification liste les tâches à échéance demain, par affaire. Vide = désactivé.'],
        'Each space can have its own colour: the app takes it while you are in that space.' => [
            'Each matter can have its own colour: the app takes it while you are in that matter.',
            'Chaque affaire peut avoir sa propre couleur : l’app la prend tant que vous y êtes.'],
        'Give the space a name.' => ['Give the matter a name.', 'Donnez un nom à l’affaire.'],
        'Look at all my open tasks across spaces and propose an overall order (deadlines, dependencies, priorities, workload). Explain briefly, and set it only once I agree.' => [
            'Look at all my open tasks across matters and propose an overall order (deadlines, dependencies, priorities, workload). Explain briefly, and set it only once I agree.',
            'Examine toutes mes tâches ouvertes dans toutes mes affaires et propose un ordre global (échéances, dépendances, priorités, charge de travail). Explique brièvement, et ne l’applique qu’une fois que je suis d’accord.'],
        'moved to space {s}' => ['moved to matter {s}', 'déplacée dans l’affaire {s}'],
        'no space "{a}"' => ['no matter "{a}"', 'aucune affaire « {a} »'],
        'no such space' => ['no such matter', 'affaire introuvable'],
        'Only General can put tasks in another space.' => ['Only General can put tasks in another matter.', 'Seul Général peut placer des tâches dans une autre affaire.'],
        'Open the conversation of this folder\'s space' => ['Open the conversation of this folder\'s matter', 'Ouvrir la discussion de l’affaire de ce dossier'],
        'Space “{a}” created.' => ['Matter “{a}” created.', 'Affaire « {a} » créée.'],
        'The task code {a} is already used by another space.' => [
            'The task code {a} is already used by another matter.',
            'Le code de tâche {a} est déjà utilisé par une autre affaire.'],
        'The tasks board of each space.' => ['The tasks board of each matter.', 'Le tableau des tâches de chaque affaire.'],
        'This space no longer exists.' => ['This matter no longer exists.', 'Cette affaire n’existe plus.'],
        'What to do first, across your spaces. Drag, or use the arrows. The assistant in General can propose an order: ask it to arbitrate.' => [
            'What to do first, across your matters. Drag, or use the arrows. The assistant in General can propose an order: ask it to arbitrate.',
            'Quoi faire d’abord, dans toutes vos affaires. Faites glisser, ou utilisez les flèches. L’assistant de Général peut proposer un ordre : demandez-lui d’arbitrer.'],
        '{a} belongs to another space: only that space or General can change it.' => [
            '{a} belongs to another matter: only that matter or General can change it.',
            '{a} appartient à une autre affaire : seule cette affaire ou Général peut le modifier.'],
        '{a} new answer(s) in other spaces' => ['{a} new answer(s) in other matters', '{a} nouvelle(s) réponse(s) dans d’autres affaires'],
        'What leaves your server, to whom, and what each space allows. Worked out from your actual settings; every request to the outside is logged (never its content).' => [
            'What leaves your server, to whom, and what each matter allows. Worked out from your actual settings; every request to the outside is logged (never its content).',
            'Ce qui quitte votre serveur, vers qui, et ce que chaque affaire autorise. Calculé à partir de vos réglages réels ; chaque envoi vers l’extérieur est journalisé (jamais son contenu).'],
        'Queries only, never your documents. Blocked in Confidential spaces unless you approve it.' => [
            'Queries only, never your documents. Blocked in Confidential matters unless you approve it.',
            'Seulement les requêtes, jamais vos documents. Bloquée dans les affaires confidentielles sauf si vous la validez.'],
        'A service outside: check its terms. Needs your approval in Confidential spaces.' => [
            'A service outside: check its terms. Needs your approval in Confidential matters.',
            'Un service extérieur : vérifiez ses conditions. Demande votre validation dans les affaires confidentielles.'],
        'Last 7 days, per space' => ['Last 7 days, per matter', '7 derniers jours, par affaire'],
        'Confidential space: a password of at least 10 characters is required, and the link ends within 30 days.' => [
            'Confidential matter: a password of at least 10 characters is required, and the link ends within 30 days.',
            'Affaire confidentielle : mot de passe d’au moins 10 caractères obligatoire, et le lien expire sous 30 jours.'],
        'This belongs to a Confidential space: the password needs at least 10 characters.' => [
            'This belongs to a Confidential matter: the password needs at least 10 characters.',
            'Ceci appartient à une affaire confidentielle : le mot de passe doit faire au moins 10 caractères.'],
        'This document is in a Secret space: nothing leaves the server.' => [
            'This document is in a Secret matter: nothing leaves the server.',
            'Ce document est dans une affaire secrète : rien ne sort du serveur.'],
        'Try it on a made-up example: its documents, its tasks, nothing real. You can take it away at any time.' => [
            'Try it on a made-up matter: its documents, its tasks, nothing real. You can take it away at any time.',
            'Essayez sur une affaire fictive : ses documents, ses tâches, rien de réel. Vous pouvez la retirer à tout moment.'],
        'Open the demonstration' => ['Open the demonstration matter', 'Ouvrir l’affaire de démonstration'],
        'Take away the demonstration' => ['Take away the demonstration matter', 'Retirer l’affaire de démonstration'],
        'Secret space: nothing from it can be shared outside.' => [
            'Secret matter: nothing from it can be shared outside.',
            'Affaire secrète : rien ne peut en être partagé à l’extérieur.'],
        'Only "New message in General": the content stays in the app. Always so for Confidential and Secret spaces.' => [
            'Only "New message in General": the content stays in the app. Always so for Confidential and Secret matters.',
            'Seulement « Nouveau message dans Général » : le contenu reste dans l’app. Toujours le cas pour les affaires confidentielles et secrètes.'],
        'Web search: "{q}" (from a Confidential space)' => ['Web search: "{q}" (from a Confidential matter)', 'Recherche web : « {q} » (depuis une affaire confidentielle)'],
        'Open the web page {u} (from a Confidential space)' => [
            'Open the web page {u} (from a Confidential matter)',
            'Ouvrir la page web {u} (depuis une affaire confidentielle)'],
        'Use the web browser ({a}) (from a Confidential space)' => [
            'Use the web browser ({a}) (from a Confidential matter)',
            'Utiliser le navigateur web ({a}) (depuis une affaire confidentielle)'],
        'It is no longer in the spaces list; its conversation, notes and tasks are kept.' => [
            'It is no longer in the list of matters; its conversation, notes and tasks are kept.',
            'Elle n’apparaît plus dans la liste des affaires ; sa conversation, ses notes et ses tâches sont conservées.'],
        'space created' => ['matter created', 'affaire créée'],
        'Move to space' => ['Move to matter', 'Déplacer vers l’affaire'],
        'Move to space…' => ['Move to matter…', 'Déplacer vers l’affaire…'],
        'Fold or unfold this space' => ['Fold or unfold this matter', 'Replier ou déplier cette affaire'],
        'Download the package, then in the other assistant open the space menu → Import a space…. Once it is there, remove it here.' => [
            'Download the package, then in the other assistant open the matter menu → Import a matter…. Once it is there, remove it here.',
            'Téléchargez le paquet, puis dans l’autre assistant ouvrez le menu des affaires → Importer une affaire…. Une fois qu’elle y est, retirez-la d’ici.'],
        'Move a space' => ['Move a matter', 'Déplacer une affaire'],
        'Packing the space…' => ['Packing the matter…', 'Préparation de l’affaire…'],
        'Space “{a}” imported: {b} messages, {c} tasks, {d} documents.' => [
            'Matter “{a}” imported: {b} messages, {c} tasks, {d} documents.',
            'Affaire « {a} » importée : {b} messages, {c} tâches, {d} documents.'],
        'A job of this space is still running. Move it once the job has finished.' => [
            'A job of this matter is still running. Move it once the job has finished.',
            'Un travail de cette affaire est encore en cours. Déplacez-la une fois le travail terminé.'],
        'A job of this space is still running.' => ['A job of this matter is still running.', 'Un travail de cette affaire est encore en cours.'],
        'Show only the jobs of this space' => ['Show only the jobs of this matter', 'N’afficher que les travaux de cette affaire'],
        'This is not a space package.' => ['This is not a matter\'s package.', 'Ce n’est pas le paquet d’une affaire.'],
        'This is not a space package (.zip).' => ['This is not a matter\'s package (.zip).', 'Ce n’est pas le paquet d’une affaire (.zip).'],
        'This space package is damaged.' => ['This matter\'s package is damaged.', 'Le paquet de cette affaire est abîmé.'],
        'Opened without asking, also from Confidential spaces and routines (never from Secret ones). Subdomains included, e.g. lemonde.fr, gouv.fr.' => [
            'Opened without asking, also from Confidential matters and routines (never from Secret ones). Subdomains included, e.g. lemonde.fr, gouv.fr.',
            'Ouverts sans demander, y compris depuis les affaires confidentielles et les routines (jamais depuis les affaires secrètes). Sous-domaines inclus, par ex. lemonde.fr, gouv.fr.'],
        'the tasks of this space' => ['the tasks of this matter', 'les tâches de cette affaire'],
        'This space\'s open tasks by status and priority, and what is due soon.' => [
            'This matter\'s open tasks by status and priority, and what is due soon.',
            'Les tâches ouvertes de cette affaire par statut et priorité, et ce qui arrive à échéance.'],
        'The request goes to the assistant in the conversation of this space; the file is made from its answer.' => [
            'The request goes to the assistant in the conversation of this matter; the file is made from its answer.',
            'La demande part à l’assistant dans la conversation de cette affaire ; le fichier est créé à partir de sa réponse.'],
        'Never opened, whatever the space and even if you approve: the assistant is told the site is blocked. Subdomains included. A blocked site wins over a trusted one.' => [
            'Never opened, whatever the matter and even if you approve: the assistant is told the site is blocked. Subdomains included. A blocked site wins over a trusted one.',
            'Jamais ouverts, quelle que soit l’affaire et même si vous validez : l’assistant est prévenu que le site est bloqué. Sous-domaines inclus. Un site bloqué l’emporte sur un site de confiance.'],
        'Request #{id} waits, in a space above Internal: open the app to read it.' => [
            'Request #{id} waits, in a matter above Internal: open the app to read it.',
            'La demande n° {id} attend, dans une affaire au-dessus d’Interne : ouvrez l’app pour la lire.'],
        'This model may not read what is said at this level: spoken answers are refused. Talk to Talia from a space at a lower level, or pick a model allowed at this level.' => [
            'This AI may not read what is said at this level: spoken answers are refused. Talk to Talia from a matter at a lower level, or pick an AI allowed at this level.',
            'Cette IA n’a pas le droit de lire ce qui se dit à ce niveau : les réponses à la voix sont refusées. Parlez à Talia depuis une affaire de niveau plus bas, ou choisissez une IA permise à ce niveau.'],
        'This folder is, or holds, a Secret space: it is not opened to anyone.' => [
            'This folder is, or holds, a Secret matter: it is not opened to anyone.',
            'Ce dossier est une affaire secrète, ou en contient une : il ne s’ouvre à personne.'],
        'This folder belongs to a Confidential space: choose an end date.' => [
            'This folder belongs to a Confidential matter: choose an end date.',
            'Ce dossier appartient à une affaire confidentielle : choisissez une date de fin.'],
        'Spaces: {list}. Switch with "/space name".' => ['Matters: {list}. Switch with "/space name".', 'Affaires : {list}. Pour changer : « /espace nom ».'],
        'No space called "{name}". Spaces: {list}.' => ['No matter called "{name}". Matters: {list}.', 'Aucune affaire « {name} ». Affaires : {list}.'],
        'Now in the space "{name}". "/space general" to come back.' => [
            'Now in the matter "{name}". "/space general" to come back.',
            'Vous êtes dans l’affaire « {name} ». « /espace general » pour revenir.'],
        '"{name}" is a Secret space: nothing of it leaves the server, so use it in the app.' => [
            '"{name}" is a Secret matter: nothing of it leaves the server, so use it in the app.',
            '« {name} » est une affaire secrète : rien n’en quitte le serveur, utilisez-la dans l’app.'],
        '"{name}" is a Confidential space: e-mail goes through mail servers and a sender is easy to forge, so use it in the app (or Signal).' => [
            '"{name}" is a Confidential matter: e-mail goes through mail servers and a sender is easy to forge, so use it in the app.',
            '« {name} » est une affaire confidentielle : un e-mail passe par des serveurs de messagerie et un expéditeur est facile à imiter, utilisez-la dans l’app.'],
        '"{name}" is a Confidential space: Telegram can read the messages, so use it in the app (or Signal).' => [
            '"{name}" is a Confidential matter: Telegram can read the messages, so use it in the app.',
            '« {name} » est une affaire confidentielle : Telegram peut lire les messages, utilisez-la dans l’app.'],
        'This is a Secret space: nothing may leave the server, and the assistant runs on a service outside. The library and tasks of this space still work; to chat here, use a model on this server (Settings → AI model).' => [
            'This is a Secret matter: nothing may leave the server, and the AI runs on a service outside. The library and tasks of this matter still work; to chat here, lower its level or ask whoever runs your assistant for an AI on the server.',
            'Cette affaire est secrète : rien ne doit quitter le serveur, et l’IA fonctionne avec un service extérieur. Ses documents et ses tâches fonctionnent toujours ; pour discuter ici, baissez son niveau, ou demandez à la personne qui gère votre assistant une IA installée sur le serveur.'],
        'This is a Confidential space: only a model under business terms (Claude API, OpenAI API, paid Gemini) may read its content, and the current one is not. Change the model in Settings → AI model, or the level of the space.' => [
            'This is a Confidential matter: only an AI under business terms may read its content, and the current one is not. Change the AI in Settings → AI, or the level of the matter.',
            'Cette affaire est confidentielle : seule une IA sous contrat professionnel peut en lire le contenu, ce qui n’est pas le cas de l’IA actuelle. Changez d’IA dans Réglages → IA, ou le niveau de l’affaire.'],
        'An app of a Secret space stays in this assistant.' => ['An app of a Secret matter stays in this assistant.', 'Une app d’une affaire Secrète reste dans cet assistant.'],
        'One folder and its subfolders, for example /Talixio. Empty: the whole library (a Confidential or Secret space\'s folder always stays out).' => ['One folder and its subfolders, for example /Talixio. Empty: the whole library (a Confidential or Secret matter\'s folder always stays out).', 'Un dossier et ses sous-dossiers, par exemple /Talixio. Vide : toute la bibliothèque (le dossier d\'une affaire Confidentielle ou Secrète reste toujours fermé).'],
        'Web search from Confidential spaces without asking' => ['Web search from Confidential matters without asking', 'Recherche web depuis les affaires Confidentielles sans demander'],
        'The search words go to your search service. Never from Secret spaces.' => ['The search words go to your search service. Never from Secret matters.', 'Les mots recherchés partent vers votre service de recherche. Jamais depuis les affaires Secrètes.'],
        'Runs on this server, but may reach the internet. Needs your approval in Confidential spaces.' => ['Runs on this server, but may reach the internet. Needs your approval in Confidential matters.', 'Fonctionne sur ce serveur, mais peut accéder à internet. Demande votre validation dans les affaires Confidentielles.'],
        'Level of this space' => ['Level of this matter', 'Niveau de cette affaire'],
        'Embeddings are shared by every space: set them in the global default' => ['Embeddings are shared by every matter: set them in the global default', 'Les embeddings sont communs à toutes les affaires : choisissez-les dans le défaut global'],
        'space {n}' => ['matter {n}', 'affaire {n}'],
        'Account saved. Choose it in a space\'s settings.' => ['Account saved. Choose it in a matter\'s settings.', 'Compte enregistré. Choisissez-le dans les réglages d\'une affaire.'],
        'Delete it? Its spaces go back to the main settings' => ['Delete it? Its matters go back to the main settings', 'Le supprimer ? Ses affaires reviennent aux réglages principaux'],
        'Space it reads' => ['Matter it reads', 'Affaire qu\'elle lit'],
        'Off by default. Only the spaces you turn on reach the shared knowledge base.' => ['Off by default. Only the matters you turn on reach the shared knowledge base.', 'Désactivé par défaut. Seules les affaires que vous activez accèdent à la base de connaissances partagée.'],
    ];

    /** One language of a list. @return array<string,string> */
    public static function in(string $lang, array $words): array
    {
        return isset(self::LANGS[$lang]) ? array_map(fn($w) => $w[self::LANGS[$lang]], $words) : [];
    }
}

<?php
declare(strict_types=1);
namespace Talixio;

/**
 * The few fixed sentences the server writes to the user itself (the assistant's answers are in the user's language
 * already; the web interface is translated in the browser, web/public/i18n.js). Language: TALIXIO_LANG, or with
 * "auto" the language of the browser that last opened the app.
 */
final class I18n
{
    public const LANGS = ['en', 'fr'];

    private const FR = [
        // 1.308.0: an agent's question in everyday words (PlainAsk)
        'This answers only what you asked here. It allows no deletion, sending, payment, merge or release you spoke of elsewhere, even if your question refers to it: ask me those again, in full.' => 'Ceci ne répond qu’à ce que tu demandes ici. Cela n’autorise ni suppression, ni envoi, ni paiement, ni fusion, ni mise en ligne dont tu parles ailleurs, même si ta question y renvoie : redemande-les-moi, en entier.',
        'Its message also speaks of a deletion, a sending, a payment or a release: your answer does not allow it, see what there is to decide.' => 'Son message parle aussi d’une suppression, d’un envoi, d’un paiement ou d’une mise en ligne : votre réponse ne l’autorise pas, regardez ce qui est à décider.',
        'Ask me again in one question that says all that my answer decides: what is deleted, sent, paid, merged or put online, and what happens if I say no. Do none of it until I have answered.' => 'Repose-moi ta question en une seule fois, avec tout ce que ma réponse décide : ce qui est supprimé, envoyé, payé, fusionné ou mis en ligne, et ce qui se passe si je dis non. N’en fais rien avant ma réponse.',
        'Its message says more, in technical words or at length: see what there is to decide.' => 'Son message en dit plus, en termes techniques ou en détail : regardez ce qui est à décider.',
        'Ask for it again, in full' => 'Redemander, en entier',
        'Nothing was sent: the question on the screen does not say all that a « yes » would decide. Look at what there is to decide, answer in your own words, or have it asked again in full.' => 'Rien n’a été envoyé : la question à l’écran ne dit pas tout ce qu’un « oui » déciderait. Regarde ce qui est à décider, réponds avec tes mots, ou fais-la redemander en entier.',
        'Nothing was sent: this agent has moved on since. Look at what it asks now.' => 'Rien n’a été envoyé : cet agent a avancé depuis. Regarde ce qu’il demande maintenant.',
        'There are several questions, one after the other.' => 'Il y a plusieurs questions, l’une après l’autre.',
        'Settle this yourself: keep what you did, or do what you recommend, write it down in one line, and go on with your work. This allows nothing that cannot be undone, and nothing you were told to leave to me: that, ask it. This is not the person\'s answer: ask for no merge on that point before they have answered.' => 'Règle cela toi-même : garde ce que tu as fait, ou fais ce que tu recommandes, note-le en une ligne, et continue ton travail. Cela n’autorise rien d’irréversible, ni rien de ce qu’on t’a dit de me laisser : cela, demande-le. Ceci n’est pas la réponse de la personne : ne demande pas de fusion sur ce point avant qu’elle ait répondu.',
        'What you ask me to decide on is not in front of me: I read your message and the files you send me, never your working folder. Put the file in ~/live/show, or write it whole in your message, in everyday words, then ask your question again. This approves nothing: it is not the person\'s answer.' => 'Ce que tu me demandes de décider n’est pas sous mes yeux : je lis ton message et les fichiers que tu m’envoies, jamais ton dossier de travail. Mets le fichier dans ~/live/show, ou écris-le en entier dans ton message, avec des mots de tous les jours, puis repose ta question. Ceci n’approuve rien : ce n’est pas la réponse de la personne.',
        'Read the list on the screen before you answer' => 'Lisez la liste à l’écran avant de répondre',
        'The {n} points are on the screen' => 'Les {n} points sont à l’écran',
        'For the other points, the technical ones:' => 'Pour les autres points, techniques :',
        'I did not understand. Say it again for someone who has not seen the code. Write in full every question you still wait on, and for each: in everyday words, what it changes for me, then two or three choices, one per line, « A) … », « B) … », the one you recommend first. No name of a file, a setting, a branch, a function or a pull request. What is technical and can be undone, settle it yourself and write it down.' => 'Je n’ai pas compris. Redis-le pour quelqu’un qui n’a pas vu le code. Écris en entier chaque question dont tu attends encore la réponse, et pour chacune : avec des mots de tous les jours, ce que cela change pour moi, puis deux ou trois choix, un par ligne, « A) … », « B) … », celui que tu recommandes en premier. Aucun nom de fichier, de réglage, de branche, de fonction ni de pull request. Ce qui est technique et peut être défait, règle-le toi-même et note-le.',
        'It has finished what it was doing, and tells it in technical words.' => 'Il a fini ce qu’il faisait, et le raconte avec des mots techniques.',
        'Ask it to say it simply' => 'Lui demander de le dire simplement',
        'It asks you something in technical words, which may touch what you always decide.' => 'Il vous demande quelque chose avec des mots techniques, et cela touche peut-être à ce que vous décidez toujours.',
        'It asks for your opinion on a technical point.' => 'Il demande votre avis sur un point technique.',
        'Let it do what it recommends' => 'Le laisser faire ce qu’il recommande',
        'your option {letter}' => 'ton option {letter}',
        '(question {n} of {of})' => '(question {n} sur {of})',
        '(It settles the technical points itself.)' => '(Il règle lui-même les points techniques.)',
        'One choice only for this question.' => 'Un seul choix pour cette question.',
        'An answer is missing.' => 'Il manque une réponse.',
        'It asks you to approve something it made, in technical words.' => 'Il vous demande d’approuver quelque chose qu’il a fait, avec des mots techniques.',
        'Say what to change.' => 'Dites ce qu’il faut changer.',
        'What it showed you was changed or deleted since.' => 'Ce qu’il vous a montré a changé ou a été supprimé depuis.',
        'Ask to see it again' => 'Demander à le revoir',
        'What you showed me was changed or deleted since: nothing of it is approved. Send it again, then ask me again.' => 'Ce que tu m’as montré a changé ou a été supprimé depuis : rien n’en est approuvé. Renvoie-le, puis repose-moi la question.',
        'It was changed or deleted since: look at it again.' => 'Cela a changé ou a été supprimé depuis : regardez-le à nouveau.',
        'it suits me' => 'ça me va',
        'to change' => 'à changer',
        'None of them' => 'Aucun',
        'This is not one of the choices.' => 'Ce n’est pas un des choix.',
        'Recommended:' => 'Conseillé :',
        'Question {n} of {of}. {ask}' => 'Question {n} sur {of}. {ask}',
        'Noted.' => 'C’est noté.',
        'Noted. The next question is there.' => 'C’est noté. La question suivante est là.',
        'A technical point' => 'Un point technique',
        'Technical questions come to you again' => 'Les questions techniques vous reviennent',
        'You said an agent should not have settled one by itself. Agents\' rights turns it on again.' => 'Vous avez dit qu’un agent n’aurait pas dû en régler une seul. Droits des agents le rallume.',
        'Your morning point: nothing waits for you' => 'Votre point du matin : rien ne vous attend',
        'Your morning point: 1 thing waits for you' => 'Votre point du matin : 1 chose vous attend',
        'Your morning point: {n} things wait for you' => 'Votre point du matin : {n} choses vous attendent',
        '1 notice of the night is in the bell.' => '1 notification de la nuit est dans la cloche.',
        '{n} notices of the night are in the bell.' => '{n} notifications de la nuit sont dans la cloche.',
        'Open it to answer on the spot.' => 'Ouvrez-le pour répondre sur place.',
        '1 mission finished' => '1 mission finie',
        '{n} missions finished' => '{n} missions finies',
        // 1.305.0: what I cannot do yet, the last message of an agent, Talia's version
        'Nothing noted: I keep here what you ask me and I cannot do yet.' => 'Rien de noté : je garde ici ce que vous me demandez et que je ne sais pas encore faire.',
        'noted' => 'noté',
        'being prepared' => 'en préparation',
        'ready to look at' => 'prêt à regarder',
        '1 thing you asked me that I cannot do yet.' => '1 chose que vous m’avez demandée et que je ne sais pas encore faire.',
        '{n} things you asked me that I cannot do yet.' => '{n} choses que vous m’avez demandées et que je ne sais pas encore faire.',
        'Asked in a confidential space, to read in Projects: {n}.' => 'Demandé dans un espace confidentiel, à lire dans Projets : {n}.',
        'Taken off the list.' => 'Retiré de la liste.',
        'It is already being prepared: follow it in Projects.' => 'C’est déjà en préparation : suivez-le dans Projets.',
        'Choose first where improvements are prepared: Projects, « What I cannot do yet ».' => 'Choisissez d’abord où les améliorations sont préparées : Projets, « Ce que je ne sais pas encore faire ».',
        'It is kept in Projects, « What I cannot do yet »: choose there where your agent team prepares it, once for all.' => 'C’est gardé dans Projets, « Ce que je ne sais pas encore faire » : choisissez-y où votre flotte d’agents le prépare, une fois pour toutes.',
        'Improvements are prepared in: {list}.' => 'Les améliorations sont préparées dans : {list}.',
        'Its session on {project} is still open: it goes on from where it stopped.' => 'Sa session sur {project} est encore ouverte : elle reprend là où elle s’est arrêtée.',
        'My agent team is already looking at what is left in {project}: I tell you when it has finished.' => 'Ma flotte d’agents regarde déjà ce qui reste dans {project} : je vous préviens quand elle a fini.',
        'What is left to code in {project}' => 'Ce qui reste à coder dans {project}',
        'My agent team reads the code of {project}, without changing anything. I tell you what is left and what to start with; you can follow it in Projects.' => 'Ma flotte d’agents lit le code de {project}, sans rien changer. Je vous dirai ce qui reste et par quoi commencer ; vous pouvez la suivre dans Projets.',
        'Improvements are only noted from now on.' => 'Les améliorations sont seulement notées désormais.',
        'Say the whole name: « {name} » is not one of my agent team\'s repositories.' => 'Dites le nom entier : « {name} » n’est pas un dépôt de ma flotte d’agents.',
        'Choose it in Projects, « What I cannot do yet », or write it to me: I do not change it by voice.' => 'Choisissez-le dans Projets, « Ce que je ne sais pas encore faire », ou écrivez-le-moi : je ne le change pas à la voix.',
        'This one was asked in a confidential space: its words do not go to a coding session.' => 'Celle-ci a été demandée dans un espace confidentiel : ses mots ne partent pas dans une session de code.',
        'Tell me first what you want me to do, then « learn to do it ».' => 'Dites-moi d’abord ce que vous voulez que je fasse, puis « apprends à le faire ».',
        'Noted. ' => 'C’est noté. ',
        'A session of your agent team will prepare it by itself; you will find it in Projects.' => 'Une session de votre flotte d’agents le préparera seule ; vous la trouverez dans Projets.',
        'It waits in Projects, « What I cannot do yet »: one touch has it prepared.' => 'Cela vous attend dans Projets, « Ce que je ne sais pas encore faire » : une touche le fait préparer.',
        'It is kept in Projects, « What I cannot do yet ».' => 'C’est gardé dans Projets, « Ce que je ne sais pas encore faire ».',
        '{project}: I have no message from you to it. What you write in the Claude app goes to it without me.' => '{project} : je n’ai aucun message de vous pour elle. Ce que vous écrivez dans l’appli Claude lui arrive sans passer par moi.',
        '{project}: not yet, it reads it at the end of what it is doing: « {text} ».' => '{project} : pas encore, elle le lira à la fin de ce qu’elle fait : « {text} ».',
        '{project}: no, it had stopped before reading it: « {text} ».' => '{project} : non, elle s’était arrêtée avant de le lire : « {text} ».',
        '{project}: yes, it was handed over on {when}: « {text} ».' => '{project} : oui, il lui a été remis le {when} : « {text} ».',
        'This assistant does not offer the Talia app yet: Settings → Talia.' => 'Cet assistant ne propose pas encore l’appli Talia : Réglages → Talia.',
        'Your phone has Talia {mine}. This assistant offers none to compare it with.' => 'Votre téléphone a Talia {mine}. Cet assistant n’en propose aucune à comparer.',
        'This assistant offers Talia {offered}. I have not seen your phone\'s yet: open Talia on it, then ask me again.' => 'Cet assistant propose Talia {offered}. Je n’ai pas encore vu celle de votre téléphone : ouvrez Talia dessus, puis redemandez-moi.',
        'No: your phone has Talia {mine}, and {offered} is ready. Open Talia on the phone and accept the update.' => 'Non : votre téléphone a Talia {mine}, et la {offered} est prête. Ouvrez Talia sur le téléphone et acceptez la mise à jour.',
        'Yes: your phone has Talia {mine}, the latest this assistant offers.' => 'Oui : votre téléphone a Talia {mine}, la dernière que propose cet assistant.',
        '1 question settled for you' => '1 question réglée pour vous',
        '{n} questions settled for you' => '{n} questions réglées pour vous',
        '1 merge made' => '1 fusion faite',
        '{n} merges made' => '{n} fusions faites',
        'Since yesterday evening: {list}.' => 'Depuis hier soir : {list}.',
        'no such rule' => 'règle introuvable',
        'unknown action' => 'action inconnue',
        'a rule needs a few words (300 characters at most)' => 'une règle demande quelques mots (300 caractères au plus)',
        'An old cloud orchestrator is still running' => 'Un ancien orchestrateur cloud tourne encore',
        'A cloud orchestrator session still calls Talixio, which no longer uses one. You can close that session; your agents now report on the board (Agents).' => 'Une session d\'orchestrateur cloud appelle encore Talixio, qui n\'en utilise plus. Vous pouvez fermer cette session ; vos agents rendent compte désormais sur le tableau (Agents).',
        'The cloud orchestrator is switched off' => 'L\'orchestrateur cloud est désactivé',
        'Its pairing is deleted. What you answered through it is kept in Agents → What I know ({n} decisions, {t} agent threads). Your agents now report on the board.' => 'Son appairage est supprimé. Ce que vous avez répondu par son intermédiaire est conservé dans Agents → Ce que je sais ({n} décisions, {t} fils d\'agents). Vos agents rendent compte désormais sur le tableau.',
        'Past days use what the provider really billed; today\'s estimates are corrected ×{factor} from the last 30 days.' => 'Les jours passés utilisent ce que le fournisseur a réellement facturé ; les estimations du jour sont corrigées ×{factor} d\'après les 30 derniers jours.',
        'Real costs read from the provider: {list}.' => 'Coûts réels lus chez le fournisseur : {list}.',
        '{name} billed ${usd} this month' => '{name} a facturé {usd} $ ce mois-ci',
        '{name}: not read ({error})' => '{name} : non lu ({error})',
        'Costs are estimated from list prices; no real bill reported yet.' => 'Les coûts sont estimés à partir des prix publics ; aucune facture réelle saisie pour l\'instant.',
        'Estimates are corrected ×{factor}, from the last {n} bills you reported.' => 'Les estimations sont corrigées ×{factor}, d\'après les {n} dernières factures saisies.',
        'Estimates are corrected ×{factor}, from the bill you reported.' => 'Les estimations sont corrigées ×{factor}, d\'après la facture saisie.',
        'The European provider ({name}) refuses its key (HTTP {code}): it has expired or was deleted. Make a new one ({keys}) and paste it in Settings → AI model.' =>
            'Le fournisseur européen ({name}) refuse sa clé (HTTP {code}) : elle a expiré ou a été supprimée. Créez-en une nouvelle ({keys}) et collez-la dans Réglages → Modèle d\'IA.',
        'Cancelled: {title}' => 'Annulé : {title}',
        'Updated invitation: {title} ({when})' => 'Invitation mise à jour : {title} ({when})',
        'Invitation: {title} ({when})' => 'Invitation : {title} ({when})',
        'This meeting is cancelled.' => 'Cette réunion est annulée.',
        'When: {when}' => 'Quand : {when}',
        'Where: {where}' => 'Où : {where}',
        'Organizer: {who}' => 'Organisateur : {who}',
        'Accept or decline it in your calendar.' => 'Acceptez-la ou refusez-la dans votre agenda.',
        "I've reached my spending limit, so I'm not calling the model right now. {budget}\nRaise TALIXIO_BUDGET_DAILY_USD / TALIXIO_BUDGET_MONTHLY_USD if needed." =>
            "J'ai atteint ma limite de dépenses : je n'appelle pas le modèle pour l'instant. {budget}\nAugmentez le budget dans Réglages → Budget si besoin.",
        "I couldn't answer: {error}" => "Je n'ai pas pu répondre : {error}",
        '(no response)' => '(pas de réponse)',
        'Done, without a word from the model. Actions run: {tools}. Check the result before relying on it.' => 'Fait, sans un mot du modèle. Actions lancées : {tools}. Vérifiez le résultat avant de vous y fier.',
        '*(stopped)*' => '*(arrêté)*',
        'Got the recording{mins}. I\'m transcribing and summarising it in the background (job #{id}): you\'ll get the summary, decisions and action items here.' =>
            "Enregistrement reçu{mins}. Je le transcris et le résume en arrière-plan (job #{id}) : vous aurez ici le résumé, les décisions et les actions à mener.",
        'Spaces: {list}. Switch with "/space name".' => 'Espaces : {list}. Pour changer : « /espace nom ».',
        ' (current)' => ' (actuel)',
        'No space called "{name}". Spaces: {list}.' => 'Aucun espace « {name} ». Espaces : {list}.',
        'Now in the space "{name}". "/space general" to come back.' => 'Vous êtes dans l\'espace « {name} ». « /espace general » pour revenir.',
        "There's no approval request #{id}." => "Il n'y a pas de demande de validation n° {id}.",
        'Request #{id} was already {status}.' => 'La demande n° {id} a déjà été traitée ({status}).',
        'Request #{id} was already handled.' => 'La demande n° {id} a déjà été traitée.',
        'Cancelled: {what}' => 'Annulé : {what}',
        'Approved: {what}. Continuing.' => 'Validé : {what}. Je continue.',
        'Done: {what}' => 'Fait : {what}',
        'Done #{id}.' => 'Fait (n° {id}).',
        'Failed #{id}.' => 'Échec (n° {id}).',
        'Cancelled #{id}.' => 'Annulé (n° {id}).',
        'Approved #{id}. Continuing.' => 'Validé (n° {id}). Je continue.',
        'Failed: {what}' => 'Échec : {what}',
        'Done: {n} approved actions' => 'Fait : {n} actions validées',
        '{n} approved actions, {failed} failed' => '{n} actions validées, {failed} en échec',
        '(routine "{title}")' => '(routine « {title} »)',
        'Jobs interrupted by a restart' => 'Jobs interrompus par un redémarrage',
        'The assistant restarted (an update or a reboot) while these jobs were running:' => 'L\'assistant a redémarré (une mise à jour ou un redémarrage du serveur) pendant que ces jobs tournaient :',
        '→ started again as job #{id}' => '→ relancé (job n° {id})',
        '→ not started again: run it again from Jobs if you still need it' => '→ pas relancé : relancez-le depuis Jobs si vous en avez encore besoin',
        'Learned a skill: **{name}**: {description}' . "\n" . 'You can see or edit it on the Memory page.' =>
            'Nouveau savoir-faire : **{name}** : {description}' . "\n" . 'Vous pouvez le voir ou le modifier dans la page Mémoire.',
        'Updated a skill: **{name}**: {description}' . "\n" . 'You can see or edit it on the Memory page.' =>
            'Savoir-faire mis à jour : **{name}** : {description}' . "\n" . 'Vous pouvez le voir ou le modifier dans la page Mémoire.',
        // shared links: the page people outside see (in their browser's language), and the notification
        'Link not available' => 'Lien indisponible',
        'This link has expired or was removed. Ask the person who sent it for a new one.' => "Ce lien a expiré ou a été supprimé. Demandez-en un nouveau à la personne qui vous l'a envoyé.",
        'Wrong password.' => 'Mot de passe incorrect.',
        'Too many wrong passwords. Try again in 15 minutes.' => 'Trop de mots de passe incorrects. Réessayez dans 15 minutes.',
        'Protected documents' => 'Documents protégés',
        'This link is protected. Password:' => 'Ce lien est protégé. Mot de passe :',
        'Open' => 'Ouvrir',
        'Not allowed' => 'Non autorisé',
        'This link is for viewing only.' => 'Ce lien permet seulement de consulter.',
        'Not found' => 'Introuvable',
        'This document is not part of the link.' => 'Ce document ne fait pas partie du lien.',
        'This kind of document can only be downloaded, and this link is for viewing only.' => 'Ce type de document peut seulement être téléchargé, et ce lien permet seulement de consulter.',
        'View' => 'Voir',
        'Download' => 'Télécharger',
        'Document' => 'Document',
        'Available until {date}.' => "Disponible jusqu'au {date}.",
        'Shared with you.' => 'Partagé avec vous.',
        'View only.' => 'Consultation seulement.',
        'Download everything (zip)' => 'Tout télécharger (zip)',
        'This folder is empty.' => 'Ce dossier est vide.',
        'Shared with Talixio.' => 'Partagé avec Talixio.',
        'Shared link opened' => 'Lien partagé ouvert',
        '"{name}"{who} was opened for the first time.' => '« {name} »{who} a été ouvert pour la première fois.',
        ' (for {label})' => ' (pour {label})',
        // confidentiality
        'New message in {space}' => 'Nouveau message dans {space}',
        'An agent asks for permission' => 'Un agent demande une autorisation',
        'An agent finished its turn' => 'Un agent a terminé son tour',
        'An agent sent a file' => 'Un agent a envoyé un fichier',
        'I answered an agent for you' => 'J’ai répondu à un agent à votre place',
        'An agent asks you a question' => 'Un agent vous pose une question',
        'An agent waits for your decision' => 'Un agent attend votre décision',
        'Proposed:' => 'Proposition :',
        'Not sent by itself:' => 'Pas envoyé tout seul :',
        'Still waiting for your decision' => 'Toujours en attente de votre décision',
        'Its listener on {machine} does not resume this session: update the listener (Connect a machine, then install it again) and restart it. Your reply waits until then.' => 'Son écouteur sur {machine} ne reprend pas cette session : mettez l’écouteur à jour (Connecter une machine, puis réinstallez-le) et relancez-le. Votre réponse attend jusque-là.',
        'Always allowed in this project (.claude/settings.local.json): {rules}' => 'Toujours autorisé dans ce projet (.claude/settings.local.json) : {rules}',
        'Allowed by the assistant: it only reads.' => 'Autorisé par l’assistant : elle ne fait que lire.',
        'Allowed by the assistant: you allowed this {n} times or more in this project, and never denied it.' => 'Autorisé par l’assistant : vous l’avez autorisé au moins {n} fois dans ce projet, et jamais refusé.',
        'Allowed by the assistant: you allowed requests like this one ({keys}) {n} times or more in this project, in at least 2 forms, and never denied them.' => 'Autorisé par l’assistant : vous avez autorisé des demandes comme celle-ci ({keys}) au moins {n} fois dans ce projet, sous au moins 2 formes, et jamais refusé.',
        'Its process is still running on {machine} (Claude Code may be waiting for its background tasks): your reply goes as soon as it ends. Stop it to send it now.' => 'Son processus tourne encore sur {machine} (Claude Code attend peut-être ses tâches d’arrière-plan) : votre réponse part dès qu’il se termine. Arrêtez-le pour l’envoyer maintenant.',
        'It says that it sent a file, but none arrived here. It may be in the Claude app only. Ask for it again, once your agent team is up to date.' => 'Il dit avoir envoyé un fichier, mais aucun n’est arrivé ici. Il est peut-être seulement dans l’application Claude. Redemandez-le, une fois votre flotte d’agents à jour.',
        'Allowed by the objective\'s rules.' => 'Autorisé par les règles de l’objectif.',
        'Refused by the objective\'s rules: {why}. The agent was told to do it another way.' => 'Refusé par les règles de l’objectif : {why}. L’agent doit s’y prendre autrement.',
        'Objective met: {title}.' => 'Objectif atteint : {title}.',
        'Objective met: {title}' => 'Objectif atteint : {title}',
        'Every check of the objective passes: the agent is asked for its report.' => 'Toutes les vérifications de l’objectif passent : l’agent rédige son rapport.',
        'Objective paused: {why}.' => 'Objectif en pause : {why}.',
        'Objective paused: {title}' => 'Objectif en pause : {title}',
        'no progress: the checks gave the same results 3 times in a row, and the project did not change' => 'aucun progrès : les vérifications ont donné les mêmes résultats 3 fois de suite, et le projet n’a pas changé',
        'it used all its runs' => 'il a utilisé tous ses tours',
        'it ran out of time' => 'il a dépassé son temps',
        'Give the objective a name.' => 'Donnez un nom à l’objectif.',
        'A check is one command in plain words (no quotes, $, ;, |, &, >, < or *): {cmd}' => 'Une vérification est une seule commande en mots simples (sans guillemets, $, ;, |, &, >, < ni *) : {cmd}',
        'A check must not change anything risky: {cmd}' => 'Une vérification ne doit rien changer de risqué : {cmd}',
        'Give at least one check: the command that says the objective is met.' => 'Donnez au moins une vérification : la commande qui dit que l’objectif est atteint.',
        'At most 5 checks.' => '5 vérifications au plus.',
        'no such objective' => 'objectif introuvable',
        'This objective is not running.' => 'Cet objectif n’est pas en cours.',
        'Only a paused objective can go on.' => 'Seul un objectif en pause peut reprendre.',
        'Its process ended before its turn did: the objective goes on, the assistant reads why.' => 'Son processus s’est arrêté avant la fin de son tour : l’objectif continue, l’assistant lit pourquoi.',
        'The assistant read the turn ({situation}): {summary}' => 'L’assistant a lu le tour ({situation}) : {summary}',
        'a question' => 'une question',
        'it is blocked' => 'il est bloqué',
        'a step is done' => 'une étape est finie',
        'an error' => 'une erreur',
        'it says it is done' => 'il se dit fini',
        'other' => 'autre',
        'An AI model stops: replaced' => 'Un modèle d’IA s’arrête : remplacé',
        '{model} stops on {date}. Your assistant now uses {to}, equivalent and from the same provider. To go back: Model and budget.' => '{model} s’arrête le {date}. Votre assistant utilise maintenant {to}, équivalent et du même fournisseur. Pour revenir en arrière : Modèle et budget.',
        'An AI model stops: choose the next one' => 'Un modèle d’IA s’arrête : choisissez le suivant',
        '{model} stops on {date}. Suggested: {to}. Answer in Model and budget.' => '{model} s’arrête le {date}. Proposition : {to}. Répondez dans Modèle et budget.',
        '{model} stops on {date}, and its provider has nothing equivalent. Choose another model in Model and budget.' => '{model} s’arrête le {date}, et son fournisseur n’a rien d’équivalent. Choisissez un autre modèle dans Modèle et budget.',
        'An AI model stopped: replaced' => 'Un modèle d’IA s’est arrêté : remplacé',
        '{model} stopped on {date}, and nobody had chosen. Your assistant now uses {to}. To choose another: Model and budget.' => '{model} s’est arrêté le {date}, et personne n’avait choisi. Votre assistant utilise maintenant {to}. Pour en choisir un autre : Modèle et budget.',
        'An AI model stopped: nothing replaces it' => 'Un modèle d’IA s’est arrêté : rien ne le remplace',
        '{model} stopped on {date}. Nothing was changed without you: no replacement is sure to stay in the same region at a close price. What uses {model} fails until you choose another in Model and budget.' => '{model} s’est arrêté le {date}. Rien n’a été changé sans vous : aucun remplaçant n’est sûr de rester dans la même région à un prix proche. Ce qui utilise {model} échoue tant que vous n’en choisissez pas un autre dans Modèle et budget.',
        'an unknown date' => 'une date inconnue',
        'This waits for you ({level}): {summary}' => 'Ceci vous attend ({level}) : {summary}',
        'An objective waits for you: {title}' => 'Un objectif vous attend : {title}',
        'Nothing of this objective waits for you.' => 'Rien de cet objectif ne vous attend.',
        'Write the reply.' => 'Écrivez la réponse.',
        'Your answer goes to the objective.' => 'Votre réponse part vers l’objectif.',
        'it waits for its usage limit to reset' => 'il attend que sa limite d’utilisation se réinitialise',
        'Claude Code hit its usage limit: the objective goes on at {time}.' => 'Claude Code a atteint sa limite d’utilisation : l’objectif reprend à {time}.',
        '*(not in the library)*' => '*(absent de la bibliothèque)*',
        'Actions run before the error: {tools}. Check them before asking again.' => 'Actions lancées avant l\'erreur : {tools}. Vérifiez-les avant de redemander.',
        // pseudonymisation (1.65.0)
        'Person' => 'Personne', 'Company' => 'Société', 'Email' => 'E-mail', 'Phone' => 'Téléphone', 'Card number' => 'Numéro de carte',
        'Social security number' => 'Numéro de sécurité sociale', 'Address' => 'Adresse', 'Project' => 'Projet', 'Other value' => 'Autre valeur',
        'sent to the model as is' => 'envoyé tel quel au modèle', 'masked for the model' => 'masqué pour le modèle',
        'Select between 2 and 200 characters.' => 'Sélectionnez entre 2 et 200 caractères.', 'Select text on one line.' => 'Sélectionnez un texte sur une seule ligne.',
        'unknown type' => 'type inconnu', 'unknown policy' => 'choix inconnu', 'no such value' => 'valeur introuvable',
        'Turn masking off and wait until every document and message is restored.' => 'Désactivez le masquage et attendez que tous les documents et messages soient restaurés.',
        'Masking is set in the server configuration (TALIXIO_PII): change it there.' => 'Le masquage est défini dans la configuration du serveur (TALIXIO_PII) : changez-le là.',
        'Stop it first.' => 'Arrêtez-le d’abord.',
        'Fleet: autonomy raised' => 'Flotte : autonomie augmentée',
        'my answers matched yours often enough. A miss lowers it again at once; you can lower it yourself in Autonomy.' => 'mes réponses ont assez souvent été les vôtres. Une erreur la rabaisse aussitôt ; vous pouvez aussi la baisser vous-même dans Autonomie.',
        'This recording is not on the server any more.' => 'Cet enregistrement n’est plus sur le serveur.',
        'Nothing was recorded.' => 'Rien n’a été enregistré.',
        'This recording is too long.' => 'Cet enregistrement est trop long.',
        'An empty piece of recording.' => 'Un morceau d’enregistrement vide.',
        'No such token.' => 'Jeton introuvable.',
        'Connecting a machine needs this assistant on https: over plain http, the token would cross the network in clear.' => 'Connecter une machine demande que cet assistant soit en https : en http simple, le jeton traverserait le réseau en clair.',
        'Write what the session should do.' => 'Écrivez ce que la session doit faire.',
        'No machine of that name has reported to the board.' => 'Aucune machine de ce nom ne s’est signalée au tableau.',
        'A session can only start in a folder this machine already reported (a session that ran there).' => 'Une session ne peut démarrer que dans un dossier déjà signalé par cette machine (une session y a tourné).',
        'This machine is not listening for new work: start the listener on it (Connect a machine).' => 'Cette machine n’attend pas de travail : lancez l’écouteur dessus (Connecter une machine).',
        'This session is not running.' => 'Cette session ne tourne pas.',
        '1 file changed: {list}' => '1 fichier modifié : {list}',
        '{n} files changed: {list}' => '{n} fichiers modifiés : {list}',
        'Library' => 'Bibliothèque',
        '"{name}" is a Secret space: nothing of it leaves the server, so use it in the app.' => '« {name} » est un espace Secret : rien n\'en quitte le serveur, utilisez-le dans l\'app.',
        '"{name}" is a Confidential space: e-mail goes through mail servers and a sender is easy to forge, so use it in the app (or Signal).' => '« {name} » est un espace Confidentiel : un e-mail passe par des serveurs de messagerie et un expéditeur est facile à imiter, utilisez-le dans l\'app (ou Signal).',
        '"{name}" is a Confidential space: Telegram can read the messages, so use it in the app (or Signal).' => '« {name} » est un espace Confidentiel : Telegram peut lire les messages, utilisez-le dans l\'app (ou Signal).',
        'This is a Secret space: nothing may leave the server, and the assistant runs on a service outside. The library and tasks of this space still work; to chat here, use a model on this server (Settings → AI model).' =>
            'Cet espace est Secret : rien ne doit quitter le serveur, et l\'assistant fonctionne avec un service extérieur. La bibliothèque et les tâches de cet espace fonctionnent toujours ; pour discuter ici, utilisez un modèle installé sur ce serveur (Réglages → Modèle d\'IA).',
        'This is a Confidential space: only a model under business terms (Claude API, OpenAI API, paid Gemini) may read its content, and the current one is not. Change the model in Settings → AI model, or the level of the space.' =>
            'Cet espace est Confidentiel : seul un modèle sous contrat professionnel (API Claude, API OpenAI, Gemini payant) peut en lire le contenu, ce qui n\'est pas le cas du modèle actuel. Changez de modèle dans Réglages → Modèle d\'IA, ou le niveau de l\'espace.',
        // no model yet
        'No AI model is set up yet, so I cannot answer. In Settings → AI model: sign in with your Claude account (Pro/Max plan), or paste an API key (Claude, Gemini or OpenAI).' =>
            "Aucun modèle d'IA n'est encore configuré : je ne peux pas répondre. Dans Réglages → Modèle d'IA : connectez-vous avec votre compte Claude (offre Pro/Max), ou collez une clé d'API (Claude, Gemini ou OpenAI).",
        'No AI model is set up yet, so I cannot answer. In Settings → AI model: choose an AI hosted in Europe, then paste the key its provider gives you.' =>
            "Aucun modèle d'IA n'est encore configuré : je ne peux pas répondre. Dans Réglages → Modèle d'IA : choisissez une IA hébergée en Europe, puis collez la clé que son fournisseur vous donne.",
        'Claude Code is not installed on this server, so your Claude plan cannot be used. Choose another model in Settings → AI model, or install it (sudo ./install.sh --with-claude-code).' =>
            "Claude Code n'est pas installé sur ce serveur : votre abonnement Claude ne peut pas être utilisé. Choisissez un autre modèle dans Réglages → Modèle d'IA, ou installez-le (sudo ./install.sh --with-claude-code).",
        // moving to another server
        'Transfer' => 'Transfert',
        'Your assistant was moved to another server ({to}). This one is paused: it no longer answers or runs routines.' =>
            'Votre assistant a déménagé sur un autre serveur ({to}). Celui-ci est en pause : il ne répond plus et ne lance plus de routines.',
        'A copy of your assistant was taken for another server, from {ip}.' => 'Une copie de votre assistant a été prise pour un autre serveur, depuis {ip}.',
    ];

    /** The language of someone outside (a shared link), from their browser. */
    public static function visitor(string $acceptLanguage): string
    {
        foreach (explode(',', strtolower($acceptLanguage)) as $part) {
            $k = substr(trim($part), 0, 2);
            if (in_array($k, self::LANGS, true)) return $k;
        }
        return 'en';
    }

    public static function tl(string $lang, string $text, array $vars = []): string
    {
        return self::fill($lang, $lang === 'fr' ? (self::FR[$text] ?? self::web()[$text] ?? $text) : $text, $vars);
    }

    private static function fill(string $lang, string $out, array $vars): string
    {
        foreach ($vars as $k => $v) $out = str_replace('{' . $k . '}', (string)$v, $out);
        return $lang === 'fr' ? self::agree($out, $vars) : $out;
    }

    /** @var array<string,string>|null */
    private static ?array $web = null;

    /**
     * The interface's French dictionary (web/public/i18n/fr.js), for the sentences the server writes that the screen only
     * shows as they are: Talia's answers without the model are said aloud from the server's text (1.128.1).
     */
    private static function web(): array
    {
        if (self::$web !== null) return self::$web;
        $js = (string)@file_get_contents(dirname(__DIR__, 2) . '/web/public/i18n/fr.js');
        $js = (string)preg_replace('/^window\.I18N = window\.I18N \|\| \{\};\s*/', '', $js);
        $js = (string)preg_replace('#^/\*.*?\*/\s*#s', '', $js);
        $d = preg_match('/^window\.I18N\.fr = (\{.*\});\s*$/s', $js, $m) ? json_decode($m[1], true) : null;
        return self::$web = is_array($d) ? array_filter($d, 'is_string') : [];
    }

    /** "fichier(s)" agrees with the number among the values (one and zero singular, more plural), as i18n.js does (audit U16). */
    public static function agree(string $out, array $vars): string
    {
        if (!preg_match('/\((?:s|x|es)\)/', $out)) return $out;
        foreach ($vars as $v) {
            $n = str_replace([' ', "\u{202f}", "\u{a0}"], '', (string)$v);
            if (!preg_match('/^-?\d+([.,]\d+)?$/', $n)) continue;
            $many = abs((float)str_replace(',', '.', $n)) >= 2;
            return (string)preg_replace_callback('/(?<!http)\((s|x|es)\)/', fn($m) => $many ? $m[1] : '', $out);
        }
        return $out;
    }

    public static function lang(App $app): string
    {
        if ($app->cfg->lang !== 'auto') return $app->cfg->lang;
        $l = $app->store->get('ui_lang');
        return in_array($l, self::LANGS, true) ? $l : 'en';
    }

    /** The language of the browser that opens the app (when the interface language is automatic). */
    public static function remember(App $app, string $acceptLanguage): void
    {
        $l = self::visitor($acceptLanguage);
        if ($app->store->get('ui_lang') !== $l) $app->store->set('ui_lang', $l);
    }

    /** To the person themselves, in the words of their profession (Trade). */
    public static function t(App $app, string $text, array $vars = []): string
    {
        $lang = self::lang($app); $word = Trade::word($app->cfg->trade, $lang, $text);
        return $word === null ? self::tl($lang, $text, $vars) : self::fill($lang, $word, $vars);
    }
}

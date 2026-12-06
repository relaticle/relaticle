---
title: Utiliser vos e-mails avec un assistant IA
description: Rela, l'assistant IA intégré, et Claude ou ChatGPT lisent vos e-mails visibles, enregistrent des brouillons et envoient. Vous approuvez ou annulez l'envoi.
order: 9
updated: "2026-12-05"
related: [help/email-and-calendar/choose-who-sees-your-email, help/ai-assistant/connect-claude-or-chatgpt, help/ai-assistant/approve-what-the-assistant-changes, help/workspace/manage-members-and-roles]
source: 5b6a4f475bfb
---

Rela, l'assistant IA intégré, lit, rédige et envoie des e-mails depuis votre boîte mail connectée, et rien ne part avant que vous cliquiez sur **Envoyer l'e-mail** sur sa carte. Claude ou ChatGPT obtiennent la même chose une fois connectés avec l'accès aux e-mails, et un e-mail qu'ils envoient attend au moins {{ fact:email.assistant_hold_minutes }} minutes pour que vous puissiez l'annuler.

:::who
Envoi : {{ fact:roles.can.email.agent_send }} Tous les rôles peuvent lire et enregistrer des brouillons.
:::

::::steps
1. Connectez une boîte mail. Voir [Connecter votre boîte mail Google](/fr/help/email-and-calendar/connect-your-google-account).
2. Demandez à Rela, par exemple « qu'a dit Lena sur les tarifs du T4 ? », « rédige une réponse qui confirme jeudi » ou « envoie à Lena la nouvelle grille tarifaire ».
3. Pour un brouillon, vérifiez la carte et cliquez sur **Approuver**. Le brouillon va dans **Brouillons** sous **E-mails**.
4. Pour un envoi, vérifiez la carte : la boîte mail, chaque destinataire, l'objet, le message et votre signature. Cliquez sur **Envoyer l'e-mail** ou sur **Ne pas envoyer**.
5. « E-mail en file d'attente » s'affiche avec **Annuler** pendant {{ fact:email.undo_seconds }} secondes. L'e-mail part ensuite de votre propre boîte mail dès que vos limites d'envoi le permettent.
::::

Chaque e-mail a sa propre carte et son propre clic. Quand Rela propose un e-mail avec d'autres modifications, approuver le plan enregistre les autres modifications, et l'e-mail vous attend sur sa carte. Le raccourci clavier n'envoie jamais d'e-mail. Il en va de même pour l'envoi d'un brouillon enregistré, l'annulation, la reprogrammation et le renvoi d'un e-mail échoué.

## Connecter Claude ou ChatGPT avec l'accès aux e-mails

1. Si l'assistant est déjà connecté sans accès aux e-mails, ouvrez **Jetons d'accès** depuis le menu de votre avatar, trouvez-le sous **Connecteurs IA** et cliquez sur **Révoquer**.
2. Ajoutez de nouveau Relaticle à l'assistant, comme le décrit [Connecter Claude ou ChatGPT à Relaticle](/fr/help/ai-assistant/connect-claude-or-chatgpt).
3. Sur l'écran de consentement, choisissez l'espace de travail et lisez ce que l'assistant pourra faire. Votre rôle détermine la liste : **Lire les e-mails que vous pouvez voir dans cet espace de travail**, **Enregistrer des brouillons d'e-mail que vous pourrez relire** et **Envoyer des e-mails en votre nom, après un délai que vous pouvez annuler**.
4. Cliquez sur **Autoriser**.

Un connecteur obtient tout ce qui figure sur cette liste. Pour donner moins à un assistant, utilisez un jeton d'accès : cochez **Lire les e-mails**, **Rédiger des brouillons d'e-mail** ou **Envoyer des e-mails** en le créant, ou cliquez plus tard sur l'icône **Autorisations** d'un jeton pour les changer.

Quand un assistant connecté envoie, vous recevez une notification comme « Claude a mis un e-mail en file d'attente », avec l'objet et les destinataires. Cliquez sur **Annuler l'envoi** dans la notification, ou annulez-le dans **E-mails**, **Boîte d'envoi**. Il part au plus tôt {{ fact:email.assistant_hold_minutes }} minutes plus tard, depuis une boîte mail que vous avez connectée vous-même, jamais celle d'un autre membre.

## Ce que l'assistant peut lire

| Niveau de partage | Ce que reçoit l'assistant |
|---|---|
| Vos propres e-mails | Tout, y compris les destinataires en Cci, sauf si une liste de blocage les masque |
| **Accès complet** | L'expéditeur, les destinataires À et Cc, l'objet, le texte du message et le nom des pièces jointes |
| **Objet et participants** | L'expéditeur, les destinataires À, l'objet et l'heure |
| **Participants uniquement** | L'expéditeur, les destinataires À et l'heure |
| **Privé** | Rien, sauf si son propriétaire vous partage l'e-mail nommément |

Vos propres brouillons et vos e-mails en file d'attente apparaissent aussi. Les conversations internes des autres membres restent masquées, et demander les e-mails d'une entreprise ou d'une personne protégée ou bloquée ne renvoie rien pour cet enregistrement. Quand un e-mail affiche moins que ce qu'il vous faut, consultez [Demander l'accès à un e-mail d'un membre](/fr/help/email-and-calendar/request-access-to-an-email).

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Destinataires | Jusqu'à {{ fact:mcp.email_max_recipients }} par e-mail, entre À, Cc et Cci |
| Message qu'il écrit | Jusqu'à {{ fact:email.assistant_max_body }} caractères, en texte brut ou en Markdown. Ni images ni pièces jointes. Votre signature par défaut est ajoutée, sauf s'il l'omet |
| Message qu'il lit | Coupé après {{ fact:email.assistant_body_limit }} caractères, et l'assistant en est informé. Il ne lit jamais le contenu d'une pièce jointe |
| Délai | Au moins {{ fact:email.assistant_hold_minutes }} minutes pour Claude, ChatGPT ou un autre assistant connecté. Rela n'en a pas, car vous approuvez chaque e-mail sur sa carte |
| E-mails en file d'attente | Les assistants que vous connectez partagent un quota de {{ fact:mcp.email_max_due }} de vos e-mails prévus dans les {{ fact:mcp.email_due_window_hours }} prochaines heures. Au-delà, l'assistant est invité à patienter |
| Changement de rôle | Si vous devenez Lecteur avant l'heure d'un e-mail en file d'attente, il n'est pas envoyé |
| Désactiver | Cliquez sur **Révoquer** pour un connecteur, ou supprimez le jeton. Un e-mail encore en file d'attente n'est pas envoyé : il reste dans la **Boîte d'envoi** sous **Échoués**, et **Réessayer** l'envoie en votre nom. Décocher les cases e-mail d'un jeton arrête seulement les nouvelles demandes, donc annulez dans la **Boîte d'envoi** ce qu'il a déjà mis en file d'attente |

Le texte des e-mails vient d'expéditeurs externes, et un assistant agit selon ce qu'il lit. Ne donnez l'envoi qu'à un assistant de confiance, et annulez tout ce que vous n'avez pas demandé.

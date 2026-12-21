---
title: Exécuter Rela sur un modèle local avec Ollama
description: Exécutez Rela sur votre propre matériel avec un modèle dans Ollama ou un autre serveur compatible OpenAI, sans fournisseur d'IA cloud ni crédits d'IA.
order: 2
updated: "2026-12-20"
related: [docs/self-hosting/overview, help/ai-assistant/choose-an-ai-model, help/ai-assistant/approve-what-the-assistant-changes]
source: e1ea427ce30a
---

Téléchargez dans Ollama un modèle qui sait appeler des outils, puis définissez `OLLAMA_MODEL` et `OLLAMA_BASE_URL` dans le `.env` de votre installation auto-hébergée pour y exécuter Rela, l'assistant IA intégré. Chaque réponse tourne alors sur votre serveur, ne consomme aucun crédit d'IA et s'arrête après {{ fact:chat.reply_timeout }} secondes.

Cette page concerne une [installation auto-hébergée](/fr/developers/self-hosting). Relaticle Cloud propose ses propres modèles, que liste [Choisir le modèle d'IA utilisé par Rela](/fr/help/ai-assistant/choose-an-ai-model).

## Connecter Ollama

::::steps
1. Installez [Ollama](https://ollama.com) sur le serveur, ou sur une autre machine que le serveur peut joindre, et téléchargez un modèle :

   ```bash
   ollama pull qwen3:14b
   ```

2. Rendez-le joignable par les conteneurs. Ollama n'écoute que sur `127.0.0.1:11434`, qu'un conteneur ne peut pas atteindre. Sous Linux, lancez `sudo systemctl edit ollama.service`, ajoutez ces lignes, puis lancez `sudo systemctl restart ollama` :

   ```ini
   [Service]
   Environment="OLLAMA_HOST=0.0.0.0:11434"
   Environment="OLLAMA_CONTEXT_LENGTH=32768"
   ```

   Gardez le port 11434 fermé à internet avec votre pare-feu.

3. Ajoutez le modèle au `.env` placé à côté de `compose.yml`. `host.docker.internal` désigne l'hôte Docker, et `compose.yml` le définit pour les conteneurs `app` et `horizon` :

   ```bash
   OLLAMA_BASE_URL=http://host.docker.internal:11434
   OLLAMA_MODEL=qwen3:14b
   ```

4. Redémarrez avec `docker compose up -d`. `compose.yml` transmet déjà les deux variables, donc aucun override n'est nécessaire.
5. Vérifiez que le conteneur joint Ollama et qu'Ollama accepte la requête de Rela :

   ```bash
   docker compose exec horizon curl -s http://host.docker.internal:11434/api/tags
   docker compose exec horizon php artisan chat:models --probe=ollama
   ```

   Le test affiche `qwen3:14b: accepted by ollama`. `model 'qwen3:14b' not found` signifie que le modèle n'est pas téléchargé. `Could not connect to AI provider [ollama].` signifie que l'adresse ne répond pas. `Timed out after 120s waiting for [ollama] to respond.` signifie que le modèle n'a pas fini de charger ou de lire le prompt en 120 secondes ; préchargez d'abord le modèle ou réessayez une fois qu'il est en mémoire.

6. Dans Rela, ouvrez le sélecteur de modèles et choisissez `qwen3:14b`. Le sélecteur affiche un modèle local par son tag. Sans clé de fournisseur cloud, **Auto** l'utilise aussi.
::::

## Proposer plusieurs modèles

Pour proposer plus d'un modèle local, pointez `SELF_HOSTED_AI_URL` vers un endpoint compatible OpenAI et listez les tags des modèles. Ollama en sert un sous `/v1` :

```bash
SELF_HOSTED_AI_URL=http://host.docker.internal:11434/v1
SELF_HOSTED_AI_MODELS=qwen3:14b,llama3.1:70b
SELF_HOSTED_AI_KEY=
```

Chaque tag devient une entrée du sélecteur de modèles. Testez-en un avec `chat:models --probe=selfhosted:qwen3:14b`. `SELF_HOSTED_AI_KEY` reste vide, sauf si le serveur demande une clé.

Rela envoie ces requêtes à l'endpoint `/v1/responses` du serveur, au format de la Responses API d'OpenAI. Un autre serveur, comme vLLM, ne fonctionne que s'il sert cet endpoint, donc testez-le avant de vous y fier. Vous pouvez définir `OLLAMA_MODEL` et `SELF_HOSTED_AI_*` ensemble.

## Choisir un modèle

Rela recherche, crée et met à jour des enregistrements en appelant des outils, donc choisissez un modèle conçu pour appeler des outils, comme `qwen3:14b`. Chaque changement attend toujours votre validation sur une carte, donc un modèle qui annonce un changement jamais proposé n'enregistre rien.

Le test vérifie que le serveur accepte une requête portant tous les outils que Rela peut appeler. Il ne prouve pas que le modèle les utilise bien, donc essayez quelques vraies demandes avant que votre équipe s'y fie. Relaticle mémorise un test réussi, et un test ultérieur ne remarque pas un serveur qui s'est arrêté. La ligne `curl` de l'étape 5, si.

Chaque requête porte les outils et les instructions de Rela, environ 26 000 tokens dans un espace de travail avec des attributs personnalisés. Ollama choisit sa longueur de contexte selon la mémoire du GPU, et une longueur courte tronque la requête. Définissez donc `OLLAMA_CONTEXT_LENGTH` à `32768` ou plus. Le chargement du modèle et la lecture de la première requête ralentissent la première réponse, et les suivantes réutilisent le cache de prompts d'Ollama. Par défaut, Ollama décharge un modèle après 5 minutes d'inactivité.

Les modèles « qui réfléchissent », comme `qwen3`, passent une partie de la limite de {{ fact:chat.reply_timeout }} secondes à raisonner avant d'appeler un outil ou de répondre, si bien qu'une demande en plusieurs étapes peut expirer sur un matériel plus lent. Un GPU plus rapide, un modèle plus petit ou un modèle sans raisonnement conçu pour les outils comme `qwen2.5:7b` garde les réponses dans la limite.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Durée d'une réponse | {{ fact:chat.reply_timeout }} secondes. La réponse s'arrête alors, et votre message reste avec une note indiquant qu'elle a atteint la limite |
| Messages | `CHAT_RATE_LIMIT_PER_MINUTE` par espace de travail, 60 par minute par défaut. `0` la retire |
| Crédits d'IA | Aucun sur une installation auto-hébergée |
| Changements | Relaticle demande aux API de Claude et GPT un seul appel d'outil à la fois. Un modèle local n'a pas ce réglage et suit seulement les instructions de Rela. Chaque changement attend toujours votre validation sur une carte |
| Recherche web | Seulement avec un modèle Claude ou GPT, jamais avec un modèle local |
| Modèles | `OLLAMA_MODEL` en ajoute un. `SELF_HOSTED_AI_MODELS` en ajoute autant que vous en listez |
| Relaticle Cloud | Les modèles locaux sont réservés aux installations auto-hébergées |

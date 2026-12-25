# Gemini relay

Rela on relaticle.com calls Gemini through this service, so the Google Cloud startup credit pays for it. Google charges Agent Platform calls to that credit, while the public Gemini API wants its own prepayment. Agent Platform's Interactions API refuses API keys, and an API key is all laravel/ai sends. The relay takes our own secret in that place and signs the call with a short-lived Google token from its Cloud Run service account. No Google key exists anywhere.

It runs as `gemini-relay` in the Google Cloud project `relaticle-ai-261224`, region `us-east4`.

## What it answers

| Request | Goes to |
|---|---|
| `POST /v1/interactions` | Agent Platform's Interactions API, streaming included |
| `GET /v1/models/<gemini model>` | the model lookup `ChatProviderCheck` makes |
| `GET /v1/models` | Agent Platform's model list, in the shape of the public Gemini API |
| anything else | 404 |

The model list fills the Gemini menu on the sysadmin AI models page. Agent Platform does not say what a model does, so the menu also shows image, speech and embedding models. "Verify and save" rejected the speech and embedding models we tried, but it accepted the image model `gemini-nano-banana-3`. Pick a text model.

A request without the right `x-goog-api-key` header gets 401. The relay logs no request or reply text.

## Settings

| Where | Name | Value |
|---|---|---|
| Laravel Cloud | `GEMINI_URL` | the service URL plus `/v1` |
| Laravel Cloud, secret | `GEMINI_API_KEY` | the relay secret |
| Secret Manager | `gemini-relay-secret` | the relay secret |

The service account `relaticle-ai` holds the custom role `geminiRelay`: `aiplatform.interactions.create` and `aiplatform.endpoints.predict`.

## Deploy a change

A deploy of the app does not deploy the relay. Build and deploy it by hand, with a new tag each time:

```sh
IMAGE=us-east4-docker.pkg.dev/relaticle-ai-261224/relay/gemini-relay:v3

gcloud auth print-access-token | docker login -u oauth2accesstoken --password-stdin https://us-east4-docker.pkg.dev
docker buildx build --platform linux/amd64 --provenance=false -t "$IMAGE" --push packages/Cloud/ops/gemini-relay

gcloud run deploy gemini-relay --project=relaticle-ai-261224 --region=us-east4 --image="$IMAGE" \
  --service-account=relaticle-ai@relaticle-ai-261224.iam.gserviceaccount.com --no-invoker-iam-check \
  --set-env-vars=PROJECT_ID=relaticle-ai-261224 --set-secrets=RELAY_SECRET=gemini-relay-secret:1 \
  --memory=512Mi --cpu=1 --max-instances=3 --concurrency=80 --timeout=300
```

`--no-invoker-iam-check` makes the address public. The relay secret is the only guard.

## Change the secret

The relay accepts one secret at a time, so Gemini replies fail between the two steps. Turn the Gemini model off in the sysadmin panel first.

1. Add a version to `gemini-relay-secret`, then deploy with its number in `--set-secrets`.
2. Put the same value in the Laravel Cloud secret `GEMINI_API_KEY` and deploy the app.

## Run it locally

```sh
docker build -t gemini-relay packages/Cloud/ops/gemini-relay
docker run --rm -p 127.0.0.1:8797:8080 -e PROJECT_ID=relaticle-ai-261224 -e RELAY_SECRET=local \
  -e LOCAL_TOKEN="$(gcloud auth print-access-token)" gemini-relay
```

Then set `GEMINI_URL=http://127.0.0.1:8797/v1` and `GEMINI_API_KEY=local`. `LOCAL_TOKEN` replaces the Cloud Run token and expires after an hour.

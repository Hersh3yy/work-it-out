# Feetness (work-it-out): read this first

You are working in Hiren's fitness-coach backend. Before doing anything:

1. Read `PROJECT.md` (the cockpit: status, run steps, issues, guide, hard parts, roadmap, diary).
2. Read `PLAN.md` (the plan: where we are, end-user description, architecture, milestones M0 to M12 each with a test, simulation scenarios, decisions, open questions).
3. Check the diary at the bottom of `PROJECT.md` for the last session, then continue from the first unticked roadmap item.

## Rules

- No app-code changes without Hiren's explicit green light. Assess, plan and write docs freely; ask before touching `.php`, config, migrations, Docker files.
- Work on a branch. Merge to `master` only when the milestone's release gate in `PLAN.md` passes and the suite is green.
- Backend first. Telegram is the main door. The app is the sibling repository `feetness-app` (Nuxt 4 PWA, reads only for now) and signs in with the `/login` link; it only consumes the API's Resources, so the API stays the contract.
- No nutrition. It was deleted on 15 Nov 2026; do not bring it back.
- Telegram does: free-text activity log, weight log, limitations ("hurt my back") and how they are going, answers to open questions, coach questions ("30 min, 3 things, go"), the coach's morning message (`/daily 7`, `/daily off`), `/undo`, `/me`, `/login`, `/better`; later `/next`. Profile, goals, stats and history live in the app.
- Every step ships with a test that runs with zero AI calls (the fakes in `tests/Fakes`) or an exact curl. Nothing without a test.
- `docs/pitch.md` is the living elevator pitch. Update it (and its change log) at the end of every working session that changes what Feetness is, does or plans, and whenever Hiren asks; then mirror it to the private page "Feetness Elevator Pitch" on claude.ai.
- Plain writing: no em-dashes, no bold-label lists, specific `file:line` evidence, honest about what is unverified.
- Code reads without comments. Every piece sits where its pattern says (ports and adapters for AI, actions for writes, observers for side effects, chains for answers, commands for slash commands, named rules, strategies for choices); names say what things are; short methods; comments only say why. Run the `clean-code-check` skill (`.claude/skills/clean-code-check/SKILL.md`) on the diff before every commit.
- Never expose service ports. A previous VPS was cryptojacked through php-fpm:9000. Secrets only in env.

## Run

```bash
cp .env.example .env
make up
docker compose exec app composer install
docker compose exec app php artisan key:generate
make fresh
make test
make test-pg
```

API on http://localhost:8088. Local AI uses a free Msty model; see `.env.example`.

## Where things are

- Routes: `routes/api.php`. Controllers: `app/Http/Controllers/Api`. AI ports and adapters: `app/Contracts/Ai`, `app/Ai`. Interpreter (classify, parse, named rules): `app/Interpretation`. Log actions: `app/Actions/SmartLog`. Chat core and Telegram: `app/Channels`. Events and listeners: `app/Events`, `app/Listeners`. Coaches: `app/Enums/TrainerPersona.php`. Test fakes: `tests/Fakes`, every AI port bound to its fake in `tests/TestCase.php` (a test of a real adapter calls `useRealAdapter(Port::class)`), helpers in `tests/Pest.php`; a fake's `failing()` is an outage, `broken()` a bug.
- Sending on its own (a retried reply, the morning message) goes through `App\Channels\ChatChannels`, one `ChatChannel` adapter per provider in `config/conversation.php` `channels`; the port throws `ChatUnavailable` or `RecipientUnreachable`.
- Telegram: `php artisan channel:telegram:setup` once, `php artisan channel:invite email` per person (one-time link), `make bot` to run the poller.
- Try the interpreter alone: `docker compose exec app php artisan log:parse "text"` (saves nothing). The whole chat path without a phone: `php artisan log:simulate --user=<id> "text"`.
- Classify step alone, per model: `php artisan classify:try "text"`, `make classify-eval`, or `/lab/classify` in a local browser. Laya runs locally with `make laya`; switch the app with `AI_CLASSIFIER=llm|laya|jev`.
- Written profile: `app/Profile/UpdateProfile.php` (rolling notes with citations), sections in `app/Profile/NoteLabel.php` (the writer picks one per note), `BuildProfile` job, `profile_versions`. Read it with `php artisan profile:show email`, rewrite now with `php artisan profile:rebuild email [--full]`, `/me` in Telegram.
- Limitations: `app/Limitations` (`RedFlags` runs before any AI, `LimitationContext` tells the reader what is on file and what the coach asked, `ExerciseLoads`, `LimitationCheck`), `app/Actions/Limitations`, the `LimitationParser` port with `SdkLimitationParser` and `LimitationAgent`. Open-question answers without AI: `app/Conversation/Answers` (`OpenQuestions::for` finds the open question, `OpenQuestionKind` says what it asks; a handler takes only a message that is wholly its answer); slash commands: `app/Conversation/Commands`; both listed in `config/conversation.php`. Sign-in links: `app/Actions/Auth`, `POST /api/auth/magic`. App reads: `OverviewController` (`GET /api/me/overview`, `GET /api/logs`).
- Reading the code yourself: `docs/code-tour.md` follows one message through the files in order.
- When the AI is down: `App\Ai\ModelChain` tries each model in a job's chain (`AI_FALLBACKS`); if all fail the message is kept (`waiting_messages`, `App\Actions\Conversation\KeepMessage`) and `App\Jobs\ProcessWaitingMessage` claims it, retries it, stores the reply and then sends it, so it is safe to run twice. Only an outage becomes `AiUnavailable` (`App\Services\Ai\AiCall`); a bug stays a bug. The AI path for free text is `App\Conversation\RespondToText`: a message can log and say how the back is, or log and ask (`App\Coach\AsksTheCoach`), receipt first, coach after.
- Compare models on one coach question, saving nothing: `php artisan coach:try "question" --model=gemini:gemini-3.5-flash-lite --model=mistral:mistral-large-4-0 [--user=email]`. One job per use in `config/ai.php` (`App\Ai\AiJob`: classify, log, limitation, coach, profile).
- AI usage: every model call lands in `ai_calls` (`RecordAiCall` on the SDK's events, tagged by `AiCall`); `php artisan ai:usage --since=30d --by=user|job|model|day`; prices and the monthly cap in `config/ai.php`.
- Talking coach (on by default, `COACH_TALKING`): `App\Conversation\TalkingReply` answers free text instead of the older pipeline in `RespondToText`; `App\Actions\Coach\TalkWithCoach` makes one `CoachChat` call (`SdkCoachChat`, `TalkingCoachAgent`) over `CoachContext::forTalking` (the chat so far, `App\Coach\Talk\ChatSoFar`, and `TheirHabits`); the model picks a `SuggestLevel` (barely, partly, fully, answer) whose named rules check the reply; a goal it heard is offered (`App\Goals\GoalOffers`) and saved on a yes (`GoalOfferAnswer`).
- Coach: `app/Coach` (`CoachContext` is everything the coach may know, `AnswerDepth` sizes answers, `App\Services\Exercises\ExerciseLine` words a saved exercise the same way in receipts, the coach context and the profile writer), `app/Actions/Coach/AnswerCoachQuestion.php` and `SendDailyCoaching.php` (the morning message, `coach:daily` hourly), the `CoachAdvisor` port with `SdkCoachAdvisor` and `CoachAgent`, limits in `config/coach.php`. Alpha steps for Hiren: `docs/alpha-launch.md`.
- The app lives in its own repository beside this one, `~/Code/feetness/feetness-app` (on the koala laptop `~/Documents/koala/feetness-app`; Nuxt 4, Tailwind 4, atoms/molecules/organisms/templates, icons in `public/sprite.svg`), deployed on Netlify; run and deploy steps in its README. It only reads this API.
- Latest direction and what waits for Hiren's go: `docs/direction-2026-11-14.md`.
- Current build order: `PLAN.md` section 5, "Next, in order". One branch only: `master`. Short feature branches merged and deleted the same session.

# Feetness, the elevator pitch

Kept current: updated at the end of every working session and whenever Hiren asks. The shareable copy is the private page "Feetness Elevator Pitch" on claude.ai (link in Hiren's notes); this file is the source.

As of 4 December 2026.

## In 30 seconds

Feetness is a fitness coach you text. You say what you trained, in your own words, and it saves every set, remembers your injuries and goals, and coaches you from your own numbers, never from a template. Your body is a crew of six: the one that lifts, the one that lasts, the one that heals. Each has a level you earned and a power you have today, computed from what you actually logged. A goal with a date is a battle: the app shows which crew members it demands and how ready they are, and the coach trains them in the time left. ChatGPT gives advice and forgets you. Feetness keeps score, and the score is real.

## In two minutes

The problem. Fitness apps make you fill in forms, so people stop. Chatbots give good generic advice, but they forget you: the same plan three days in a row, "moderate weight", no idea your back hurt last week.

How it works. You text the bot on Telegram from the gym: "bench 3x5 70, what next?". It saves the bench as sets with loads, checks the exercise against your active injury, and the coach answers from your own history: the load you lifted last time, the goal you stated, how the injury is going. A written profile is rebuilt from your messages and cites them, so nothing in it is invented. Every morning the coach writes first with what today is for. The app on your phone shows the facts, the notes and the injuries. No passwords: a one-time link from the bot signs you in.

The game. Your body is a crew of six, two per energy: the one that lifts (strength, power), the one that lasts (endurance, core), the one that heals (mobility, recovery). Each member has a level that only grows with training done, a power that rises and falls with what you can do today, and HP that drops the day after you worked it and recovers with rest. A goal with a date is a battle: a rave in two weeks, a 5k in two months, carrying a fridge next month. The battle demands certain members; the app shows readiness, and the time left decides the plan: two weeks out you taper and rest, two months out you build.

Why it is different. The numbers are real: every level comes from a method with a source, computed in code, never written by the model. Rest and injury never cost you anything. The coaches are three mentors with distinct voices, each the master of one energy. And it runs on an EU model, so your health data stays in Europe.

## Where it stands

Live for one person (Hiren) since 18 October 2026, on Mistral Medium (EU) since 17 November. Outside testers and subscribers wait for a roadmap Hiren will set (ClickUp 123kjkdrdn2); until then backups and server hardening are left out on purpose, and the AI budget is 2 euros a week.

| Works today | Status |
|---|---|
| Free-text logging over Telegram: sets, loads, per-set lists, runs, body weight | live |
| Injuries: red-flag words answered before any AI, area and severity stored, how it is going, load checks on receipts | live |
| The coach: questions and a morning message from the person's own history, three voices | live on Mistral Medium (EU) since 17 November |
| Several coaches: the morning message is a huddle where Lt. Surge (strength, power), Shen (endurance, core) and Latika (mobility, recovery, injuries) each say one line about today; through the day the bot answers as the guide; `coach:review` lists every plan beside what was done after it with six checks | live since 4 December |
| The written profile, rebuilt from logs with citations | live |
| The app: home with facts, notes, injuries, the six qualities with level, power and today's readiness, goals, and the week's volume broken down by session and exercise; the log history with sets as they were done; sign-in by one-time link | runs locally on main since 1 December; Netlify and HTTPS are the next steps |
| Safety: no message lost when the AI is down, a per-person limit, a spend cap, danger words first | live since 17 November |
| Parsing every common way people text a workout: timed and distance sets, supersets with rounds, bodyweight, assisted help, effort, pounds and miles | live since 17 November |
| The game's foundation in plain words: three energies, six qualities each with a level, a power and today's readiness, one exercise catalogue, daily snapshots | live since 17 November |
| Goals with a date: "rave on 13 December" is saved and its date asked when missing; /goals shows build or taper and how ready each demanded quality is | live since 17 November |
| The coach, the morning message and the app read the qualities and goals; the receipt says what a workout trained | live since 17 November |
| A conversation, not a form: the reader keeps everything said beside the sets (a past load, a reason, a plan for another day, a feeling, a question) and the receipt says it back; every log gets the coach's comment or one question back; plans are new each time and start from what was just logged | live since 4 December |
| Battles: a goal with a date calls on the crew members it needs; /goals shows them as a picture with days left and how prepared each member is, and after the date a verdict (won or not by his own number, or how he arrived for an event) | live since 4 December |
| The weekly talent point: /focus lifting, endurance or recovery picks what the week leans on, and the coach plans the week that way | live since 4 December |
| Level-up cards: a picture after the log that raises a member, once per level; the app's Home is the crew | live since 4 December |
| The crew: his movements (squat, hinge, push, pull, run, hold) as his own creatures, each with a level that only goes up with training, a power for now and HP for today; /crew shows the roster as a picture, /crew squat one member's card with what the next level takes | live since 4 December |
| The game, first parts: HP per body part (a squat today tires the hips and lower back for tomorrow, the shoulders stay fresh) that the coach plans around, and /chronicle, the week's chronicle as a picture (days trained, new bests, levels gained, battles closed) | live since 4 December |
| /week in Telegram: a picture of this week's sessions and kilograms and how ready each of the six qualities is today, drawn on the server with no AI and no outside service | live since 4 December |
| A lift book computed in code: every lift's last sets and its next step (2.5 kg when every set was done), which the coach copies instead of inventing loads; plans with a load from nowhere fell from 5 of 12 to 2 | live since 4 December |
| Recommendations he can trust, fixed at the source: the morning message opens with what was logged yesterday, computed in code; its closing question is chosen in code (body weight, the limitation, never yesterday's again); a goal only from the goals table; a warm-up set and the work sets of one lift stay one entry; "5m 3sec 0.57km" reads right and no pace is asked; a restated entry corrects it; a cable load per side stays per side; a second body area in one message gets its own limitation | live since 4 December |
| Body-part scores from science: hard sets per muscle group in the last 7 days against the 10 a week research links to growth, helper muscles counting half, legs also counting cardio minutes against the WHO's 150; /body shows them on a front and back figure, and the coach leans a free plan toward a fresh, low group | live since 13 December |
| The weekly battle: training days this week against his own target, on top of /goals and in the Sunday chronicle, which now arrives by itself on Sunday evening | live since 13 December |
| The talking coach: one reply per message that reads the chat so far (a sport tomorrow, days off, a pace that felt too fast) and decides how much to suggest: a line after a log, his own outline kept and filled, a full session only when he leaves it to the coach; goals are offered and saved on a yes | built 14 December, replayed on 17 of his real messages |
| Sport battles: "snowboarding tonight" is a battle the coach offers, calling on the crew members the sport needs (squat, hinge and hold for snowboarding), readied before and kept fresh on the day | live since 14 December |
| /lift squat: his estimated one-rep max per session as a curve, the kg the next level takes, and a "new best" line on the receipt when a log beats every earlier one | built 14 December |
| The world on top: names, art, the roster and battle screens | designed, waits for the creative session |

Measured: 628 automated tests on master, none of which call a model; about 4.5 seconds for a log with the coach's comment, about 2.3 for a question, on the EU model; about 2 cents per log with its comment, about $2.30 a month per person at two logs, two questions and a morning message a day.

Measured in production, 17 to 23 November (the first Mistral week): 33 model calls, none failed, every morning message out at 08:00, 24 cents for the week, so about $1.17 a month at Hiren's real rate. Judged reply by reply: of 15 replies, 1 right, 6 partly right, 8 wrong. Most of the misses are what the unpushed conversation thread is for (the coach saw nothing Hiren said beside the numbers); three are new and go into the sprint: the morning message asked the same question six days running, one lift's work sets were dropped by the reader, and a correction was logged as a second entry.

Measured in production, 24 November to 1 December: 14 replies, 5 right, 7 partly, 2 wrong; every workout log read right; 26 calls, 20 cents, about $0.93 a month. Plan reasoning measured on a copy of production the same day: Medium 3.5 with reasoning "high" took 43 seconds and 6.6 cents per plan (against 2.5 seconds and 1.2 cents), one call of twelve failed, and the plans were not better at reading his numbers; the code fixes did more, so reasoning stays off.

## What comes next

1. Hiren pushes master and the app's main; then tells the bot his goals once and about his shoulder. The first week of messages after the push is the test of the conversation thread and the 1 December fixes.
2. The next sprint (ClickUp 123kjkdrf3y): the game from the direction doc in code (plain or game words, movement members with Level as their high-water mark, body-part HP, battles, the weekly talent point) and pictures in its look: the /crew roster, a member card, promotion and battle cards, the Sunday chronicle, and the app's Home as the roster; later a session coach picked from the session or with a /command.
2. Phase 3, all in on the game, brainstormed as a duo and written up in `docs/game-direction-2026-11-17.md`: the creature is the movement (squat, hinge, push, pull, carry, run, hold) with the body parts underneath for HP; Level is the lifetime high-water mark of Power on a standards ladder; the home screen is the roster with today on top; a battle resolves into a verdict for an event and a result that moves power for a test; one talent point a week picks which energy leads the next block. Six of these went to a stakeholder room as a short deck; the room's answers, the starting roster, the coach split and the names and art are open.
3. Part 1 starts now, small and testable: topic cards the coach picks up (the squat's form, legs, the big three; running's pacing) tested with zero AI calls, and the watch: Garmin's sleep, resting heart rate and runs pulled nightly through the free personal API into Root (recovery) and Current (endurance), with a 28 day resting heart rate baseline, so HP has last night in it. The roster screens follow the moment names exist.
4. Other activities (padel, cycling, swimming, climbing, yoga, walks) with their qualities, and a better conversation: a coach that keeps a thread over days and answers from the person's own numbers.
5. Still from the foundation: measures for power and mobility; plans toward a goal computed in code; the first two testers.
6. Phase 4, once Feetness knocks Hiren's own socks off: a free tier and two paid tiers.
7. Later: a second chat app (Signal), voice notes, the body map.

## Change log

| Date | What changed in the pitch |
|---|---|
| 2026-12-14 | Gamify round 2: sport days are battles for the crew, and his estimated max shows as a curve with the next level marked. |
| 2026-12-14 | The talking coach: after a week of plans that ignored what he said, one coach that reads the conversation and suggests barely, partly or fully. |
| 2026-12-13 | Pushed: body-part scores, the weekly battle and /body; the first Sunday chronicle went out on its own. |
| 2026-12-09 | Pushed: the first-week fixes (answers shaped by what he asks for, soreness heard, plain words in chat, the morning spares recovering parts). |
| 2026-12-04 | Pushed: everything since 17 November is live (deploy 161). |
| 2026-12-04 | Battles with verdicts; the game sprint's building is done, the push is next. |
| 2026-12-04 | The weekly talent point: he picks what the week leans on and the coach follows it. |
| 2026-12-03 | Night: level-up cards in Telegram and the app's Home as the crew. |
| 2026-12-03 | The crew: Hiren chose the roster and the words; his movements are creatures he trains, levels only go up; /crew and member cards as pictures. |
| 2026-12-03 | The game sprint started: HP per body part and the week's chronicle as a picture; the roster, member card and wording wait for Hiren's three decisions. |
| 2026-12-02 | Next sprint set by Hiren: gamify it, with visuals inspired by the game. |
| 2026-12-02 | /week sends the week as a picture in Telegram, the first of the visuals Hiren asked for. |
| 2026-12-01 | Night: the lift book, so plans take loads from his own logs (loads from nowhere 5 of 12 to 2); visuals in Telegram proposed. |
| 2026-12-01 | Evening: several coaches as Hiren chose them, a morning huddle of the three and the guide the rest of the day; a review of every plan against what was done showed loads are the gap left. |
| 2026-12-01 | Hiren's new order: recommendations, seeing data and progress, coaches, a bit more spend (2 euros a week). Audit of 24 Nov to 1 Dec: 5 of 14 right (was 1 of 15). Recommendation misses fixed at the source on master; the app's Home shows the six qualities, goals and the volume breakdown; plan reasoning measured and left off. No backups or hardening while it is just Hiren. |
| 2026-11-23 | First production week on Mistral audited: every morning message sent, nothing failed, 24 cents for the week ($1.17 a month at the real rate); 1 of 15 replies right, 8 wrong. Sprint of 24 to 30 November set (ClickUp 123kjkdr0q2); testers moved past the sprint. |
| 2026-11-23 | The game direction decided as a duo: the movement is the creature, Level is the high-water mark of Power, HP gets body parts and the watch, a verdict or a result per battle, one talent point a week, topic cards for the coach. Part 1 is topic cards and the watch; the roster waits for names. Six questions sent to the stakeholder room. |
| 2026-11-18 | A conversation, not a form: the reader keeps the rest of the message, every log gets a comment or one question back, plans are new each time and react to the day. Measured on the EU model: about 2 cents per log, $2.30 a month. Merged to master on Hiren's go after the before and after. |
| 2026-11-17 | Next phase set by Hiren: all in on the game (brainstorm first), Garmin as the start, other activities and a better conversation; a free and two paid tiers come only after it impresses him. |
| 2026-11-17 | Everything up to now is on master: MVP week 1, every workout form, the game's foundation, `user:delete` and a privacy notice. Production moves to Mistral once Hiren sets the variables. |
| 2026-11-16 | Phase 2 built on branches and pushed: qualities with level, power and readiness, one exercise catalogue, dated goals with build or taper, the receipt and morning message naming what was trained; parsing of every common workout form. Power and mobility unscored until a test exists. |
| 2026-11-15 | First version. The game model set: three energies with a coach each, six crew members, level, power and HP per member, dated goals as battles. EU-only models decided (Mistral). |

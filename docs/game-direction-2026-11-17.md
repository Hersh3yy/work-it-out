# Game direction, phase 3: the brainstorm of 17 to 23 November 2026

Status: a duo brainstorm between Hiren and Claude, written up on 23 November because Hiren closed off for the night. Six decisions went to a stakeholder room as a short deck (Feetness Game Decisions, eleven slides, in Hiren's Downloads folder and as a private page). Where the room has not answered, this document says what the duo picked and marks the item open. It builds on `docs/game-brief-2026-11-15.md` and `docs/rpg-direction-2026-11-14.md` and replaces them where it says so.

## What is fixed

These came in with the brief and nothing in the brainstorm moved them.

- Original names and art only. No Pokémon names, types, badges or look, in the product or in the code.
- Real science behind every mechanic: fitness and fatigue, the interference effect, supercompensation, recovery per muscle group. No made-up numbers; every constant in `config/fitness.php` keeps its source line, and "from memory, to verify" stays until it is verified.
- Three energies, three coaches: Lt. Surge, Shen, Latika.
- Level only goes up. Power is the current measure. HP is today.
- A dated goal is a battle.
- Theme at the edge: game words live in the wording layer, domain code stays plain.
- Ports and adapters, actions, observers, enums as strategies. Tests call no model.
- EU-only models (Mistral Medium 3.5 EU, retires 30 April 2027).
- One user. No multi-user features. A person's name and identity never reach the AI.
- Garmin's free personal API (October 2026, pull only, own data) is the start of the phase.

## The decisions

Each decision names the options that were on the table, what was rejected and why, and whether it is settled or waits for the room.

### 1. The creature is the movement

Options: the quality (as the brief of 15 November assumed), the movement, the body part.

Pick: the movement. Squat, hinge, push, pull, carry, run, hold. Each has a record a person can say out loud: squat 100, run 12 km, plank two minutes. Hiren's own example, "I once squatted 100 kilos", is a sentence about the squat, not about a quality called strength. A new movement logged for the first time joins the roster at level 1.

Rejected: the quality, because its level is abstract ("best strength ratio over any lift" is nothing anyone feels). Rejected: the body part as the creature, because a lifetime level per body part is fuzzy and the game turns into anatomy.

Kept from the body part option: the body parts sit underneath for HP. A squat and a deadlift are two members, but both load legs and lower back, so after either one both are tired tomorrow. The catalogue already knows what every exercise loads (`Quality::leansOn()`, `config/exercises.php`).

Open: the starting roster. The catalogue has eleven movement patterns and eleven on a phone is too many to love. The duo leans to six or seven to start, with the roster allowed to grow. Open: the room's confirmation.

### 2. Level is the lifetime high-water mark of Power

Options: Level as training history (the 15 November decision: one point per session, `QualityLevel` sums `quality_snapshots.level_points`), or Level as the highest Power ever reached, read on a standards ladder.

Pick: the high-water mark. Hiren on 22 November: if he ever squatted 100 kg and stopped, the high level still exists while the power is low. That is a record, not a session count. Level then only goes up by definition, which the foundation promised. The session count stays as a side stat on the member screen (it is honest and already computed).

Rejected: training history as Level, because it rewards showing up rather than getting somewhere, and it cannot say "squat 100" to anyone.

Consequence for the code: `QualityLevel` changes meaning or gets a sibling for movements; the ladder needs the strength standards verified (they are marked "from memory, to verify" in `config/fitness.php`). Open: the ladder thresholds per movement and their sources.

### 3. HP is today, from the step table now and the watch next

Options: the step table alone (40/40/70/100 after training, limitation caps, illness cap), the step table plus body parts, sleep and resting heart rate, or a full fitness and fatigue model.

Pick: the step table stays, body parts come underneath (a muscle group needs 48 to 72 hours, so the member that shares legs with yesterday's squat is tired too), then last night's sleep and resting heart rate from the watch lighten or lift HP. A fatigue term in the Banister sense (fitness time constant about 40 to 45 days, fatigue about 15 days) comes later, once there are months of watch and log data to fit it on.

Rejected: the fatigue term now, because there is no data to fit it and inventing the constants breaks the no-made-up-numbers rule.

### 4. The coach split

Options: the brief (Lt. Surge: strength, power; Shen: endurance, core; Latika: mobility, recovery) or Hiren's 22 November version (Lt. Surge: lifts, endurance; Shen: cardio, mobility; Latika: core, recovery), which he called adjustable.

Settled: core moves to Latika with recovery. That reads well: the quiet coach owns the trunk and the rest.

Open: what "endurance" means in Hiren's split. If endurance is cardio, then hard lifting and hard cardio sit with one coach, and the interference effect (the conflict between the two in one week) becomes an argument inside Lt. Surge instead of a tension between two coaches, which is where the game gets its drama. If endurance means muscular endurance (high reps, carries, holds), the split holds. The duo's pushback stands; the room decides.

### 5. The home screen is the roster with today on top

Options: the roster alone, the day first with the roster behind it, the roster with today's field as the first row.

Pick: the roster with today's field as the first row. The world is visible at a glance and today's battle or session is the first thing the eye lands on.

Rejected: the roster alone, because it hides what to do today. Rejected: day first, because it hides the world, and the world is the point of phase 3.

Screens agreed in outline: roster, a member, a battle, the Sunday chronicle. All of them are Telegram messages (text with a small amount of structure), not an app. Open: the Sunday chronicle's exact shape.

### 6. What a battle resolves into, and what you win

Options: a verdict on the day, the result moves power, every battle pays a talent point.

Pick: a verdict for events (a rave, a hike with friends: on the date the battle closes with how ready each demanded member arrived and the chronicle writes it up), the result moves power for tests (a 5k, a lift, a carry: the result is logged, power moves, a milestone earns a promotion card with the real number), and talent points come from the week, not from the battle: one point a week that says which energy the next block of training leans toward. That is a choice, not a currency, and it is what a plan is anyway.

Rejected: a talent point per battle, because a reward for showing up is a streak under another name, and a point tied to readiness would punish a bad night's sleep.

Open: whether a talent point can be saved up. Open: the promotion card's thresholds (the ladder of decision 2).

### 7. Topic cards: reading material the coach picks up

Hiren's idea of 22 November, accepted as is. Per movement, quality or thing to work on there is a short card: the squat has form, legs, strength, the big three; running has pacing and the ten percent rule; mobility and stamina have their own. A card holds best practices and what a number means. Formulas stay in code; the card never computes.

Shape in the code: an enum per topic with its short text, the catalogue entry names its topics, the coach turn picks at most three cards for the message at hand, a test asserts that a squat message yields the squat form card with zero AI calls.

### 8. The watch

Garmin's personal API: a key per person, pull only, own data, activities as JSON and FIT, sleep and heart rate as JSON. The key is stored encrypted and never logged.

Shape in the code: a `WatchData` port with plain data objects (a night of sleep, a resting heart rate reading, an activity), a Garmin adapter, a fake adapter for tests, a nightly pull. Sleep and resting heart rate feed Root readiness and HP; runs feed Current (endurance power). A 28 day resting heart rate baseline; a reading more than about 5 bpm above it flags incomplete recovery (a convention in the recovery literature, to verify and source before it ships).

First check before building: whether the personal FIT files are complete enough to use, or whether the JSON summaries carry what we need.

### 9. Theme: plain words and game words

A `Theme` strategy with two cases, plain and game. Every line the person sees goes through it; the domain never says "member" or "battle". The receipt, the morning brief and the chronicle each have a plain and a game wording.

Open: whether the coaches speak game words always, never, or only on the game screens. Not discussed to the end.

### 10. Where part 1 starts

Options: the roster first, the watch first, the reading material first.

Pick: topic cards and the watch now, small and testable, while the creative session runs. The roster the moment names and art exist. Each step ends in a test and ships on its own.

Rejected: the roster first, because screens would be built twice if decision 1 or the art changes shape.

## Decided by Hiren on 3 December

- In his words: like that kind of world, but instead of monsters you train yourself; your own creatures need training to get a higher level. The creatures are his movements.
- Plain words in the chat; game words (level, HP, power, battle) only in the pictures the bot sends.
- The starting roster: squat, hinge, push, pull, run and hold. Carry joins later.
- Plain movement names and simple shapes (a round token with the first letter in the coach's colour) until the creative session.
- The weekly talent point does not save up (4 Dec): one pick a week, `/focus`, changeable within the week.
- Built the same day: `App\Fitness\Member` and `Crew` (Level as the high-water mark of power in tenths of the standard, HP from the body parts of each member's signature exercise), `/crew` and `/crew <member>`, body-part HP, `/chronicle`.

## What is still open

- The room's answers to the six questions of the deck.
- The starting roster if the movement wins (six or seven of the eleven patterns).
- What "endurance" means in Hiren's coach split, and so the final split.
- Whether the coaches speak game words always, never, or on game screens only.
- The exact shape of the Sunday chronicle.
- The promotion ladder per movement, with verified strength standards and sources.
- Whether a talent point can be saved up.
- Names and art, from the creative session.
- What one week of play feels like for Hiren: sketched in the deck, not yet confirmed by him.
- Whether Garmin's personal FIT files are complete enough.

## The science spine

Every mechanic above rests on one of these. Each needs a source line in `config/fitness.php` or a method card before the number ships.

- Fitness and fatigue (Banister): performance is fitness minus fatigue, fitness decays over about 40 to 45 days, fatigue over about 15. Used later for the fatigue term in HP.
- Recovery per muscle group: 48 to 72 hours between hard sessions for the same muscles. Used for body-part HP.
- The interference effect: hard strength and hard endurance in one week blunt each other. Used for the tension between coaches and for the weekly talent point.
- Supercompensation and the taper: about half the volume for one to two weeks while keeping intensity. Already in the goal phases (taper 14 days).
- Resting heart rate above a 28 day baseline by more than about 5 bpm flags incomplete recovery. Used for HP from the watch.
- Strength standards ladders (novice, intermediate, advanced) per lift and body weight. Used for Level. To verify.

## Build steps

Each step is one small commit and ends in a test that calls no model.

Part 1, now, while the room and the creative session run:

1. `Topic` enum with the short text of each card; the catalogue entry names its topics. Test: the squat entry lists form, legs, strength and the big three.
2. The coach turn picks at most three cards for the message at hand and puts them in front of the context. Test: a squat message yields the squat form card and nothing about running, with zero AI calls.
3. `WatchData` port with plain data objects (sleep night, resting heart rate, activity) and a fake adapter that reads recorded files. Test: the fake returns last night from a recorded JSON file.
4. Garmin adapter for the personal API; the key stored encrypted, never logged. Test: the adapter parses recorded Garmin JSON into the port's objects; a test asserts the key never appears in a log line.
5. A nightly pull action, idempotent. Test: running it twice for the same night stores one night.
6. Resting heart rate baseline over 28 days and the flag above it. Test: a reading 6 bpm above the baseline flags, 4 bpm does not, with the threshold read from config with its source line.
7. Sleep and the flag feed `QualityReadiness` for recovery and the HP of every member. Test: a short night caps readiness as the table says, a flagged morning lowers it further, neither ever blocks training.
8. Runs feed the endurance power measure. Test: a recorded 5k run moves endurance power.
9. The morning brief says last night. Test: the wording names the sleep and the resting heart rate in plain words.

Part 2, once the room has answered and names exist:

10. `Theme` strategy with plain and game cases; every person-facing line goes through it. Test: the same receipt renders in both wordings and the domain holds no game word.
11. Movement members with Level as the high-water mark of Power on a ladder; `QualityLevel` replaced or joined. Test: power drops after a break and level does not.
12. Body-part HP from what the catalogue says each exercise loads. Test: a squat today tires the deadlift for tomorrow.
13. The roster screen as a Telegram message with today's field on top. Test: the render lists the members with level, power and HP and today's battle first.
14. The member screen. Test: the record, the session count and the next rung of the ladder.
15. The battle screen and its resolution: a verdict for an event, a result that moves power for a test, a promotion card on a milestone. Test: one of each.
16. The weekly talent point: a choice of which energy leads the next block. Test: the plan for the week leans the chosen way.
17. The Sunday chronicle. Test: a week of logs renders a chronicle that names the battles that closed.
18. Verify the strength standards and the recovery conventions; replace every "from memory, to verify" with a source. Test: the config test asserts no constant lacks a source line.

Later: the fatigue term in HP once months of watch data exist; other activities (padel, cycling, swimming, climbing, yoga, walks) as members.

# Waddamburo AI battles

Each online battle starts with an authenticated `POST /api/wdb/ai/battles`.
`WaddamburoAiBattles` freezes the seed, version, chart/options/support identity,
and prior verified timing. An unplayed setup is reused for the same selection;
once uploaded it is bound to that play ID and player. Home tokens cannot select
another BAID; cabinet tokens use their existing player-upload permissions.

A signed-in player without a connection still plays ranked: the client picks the
seed, plays the frozen online tuning and uploads the play later with its seed,
base chart hash (`ai_base_sha256`) and AI-don's starting timing
(`ai_prior_median_ms`, `ai_prior_variance`), and the rules it was played with (`ai_version`). The server creates the setup from
those on upload and verifies it like any other. The starting timing is trusted
(range-checked): AI-don plays perfectly until the player's first 可 or 不可 and
learns from the play's own hits, so it rarely matters.

All AI plays and replays are retained, including losses and failed gauge clears.
Failed normal plays and Dan runs remain local. AI ordinary scores use the same
scoring and leaderboards as normal plays.

`WaddamburoScorer` sends trusted setup context to the game's `--rescore` process.
The shared simulator returns sections, timing and counts; client claims do not
award anything. An older client (no setup and no seed) or incompatible simulator leaves
the battle unverified while retaining its ordinary score. Derived support charts
must match the approved base's deterministic simplification.

Only verified battles whose base was approved when the setup was issued count
for progression. The base must still be approved when verification runs. Support
wins and wins without a gauge clear count toward the win total, but rank points
require the standard chart, a win, a clear, and the current rank's star threshold.
First-win and high-level bonuses follow the Green ladder. Awards are recalculated
in play order after delayed uploads, rescores, and moderation; hidden
and restricted plays are excluded. Synced `ai_plays` contains only verified,
eligible results. The play page shows the checked sections, points and progress;
unverified claims are labelled and do not appear as wins.

## Rollout

Deploy the migration adding `wdb_ai_sessions` and verification columns before the
API code. Deploy the matching game scorer and client together. Run the existing
`php artisan app:rescore-waddamburo-plays --all` when updating scoring rules.
Old AI plays have no trusted setup and cannot retroactively earn online awards.
An older scorer can still rescore ordinary scores, but cannot verify AI battles.
The model is version 2 (AI-don plays every note a 良 until the player's first 可 or 不可;
songs whose last note comes before 100 s have 3 sections, 60 s in version 1). Model changes
must add a version and retain older ones so stored sessions remain reproducible. A setup
keeps its version; an offline battle names its own (`ai_version`, missing: 1). Raise
`WaddamburoAiBattles::VERSION` only together with a scorer that knows that version.

Apply the additive schema migration with the normal deployment migration step
(`php artisan migrate --force`).

## Pending

The rank 10+ challenge folder and actual reward grants (titles, songs, costumes)
are not implemented. This change keeps verified win totals for that work.

## Nijiiro's win rewards

The Nijiiro frontend hands out its own rewards at the same wins
(`WaddamburoUnlocks::NIJIIRO_AI_BATTLE_REWARDS`). They go on Waddamburo's one
cosmetics row: Nijiiro numbers costumes and titles as Green does and adds to them,
and the game shows the default for a part its release lacks. Costumes and puchi lock
in "Only what I earned" until the wins are verified; the titles are then in the
website's official titles too (`title-catalog.json`, range `waddamburo`).

`PUT /api/wdb/rewards/nijiiro` (`seen`, `title_id`, `costume`, `preset`; cabinets add
`baid`) records the win count handed out (`wdb_nijiiro_rewards_seen`, in the profile
as `nijiiro_rewards_seen`) and wears a title or costume. It answers what it `refused`:
the game shows a reward before its win is verified, and asks again.

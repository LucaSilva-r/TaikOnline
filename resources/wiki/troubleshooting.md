Start with the symptom below. Waddamburo's own screens need no game data, so switching to them (**Settings → General → Frontend**) is a quick way to tell a problem with your game files from a problem with Waddamburo.

## The game does not start

Use the release that matches your system (see [Getting started](getting-started#download)). On Linux, make the AppImage executable. On a Mac, right-click the app and choose Open the first time.

If the game starts with Waddamburo's own screens instead of Green's, it did not find your copy: Waddamburo must be inside **USRDIR**, beside **data**, or have [imported it](getting-started#optional-use-your-own-copy-of-green), and it must be Green Ver.

If a skin breaks the menus, **Shift+Escape** opens the built-in menu, where you can choose another one.

The startup screen shows loading checks. If one stops with **NG**, record the check name, error number, and message. A crash screen also gives a crash-log path. Keep that information when asking for help.

If you built from source and see an incompatible native-library ABI or a missing decoder message, use native libraries matching that source revision. Follow the [build guide](https://github.com/LucaSilva-r/Waddamburo-public/blob/master/BUILDING.md); changing song folders will not fix a native-library mismatch.

## A song or library is missing

A library that could not load shows a **Library not loaded** notice at startup. Open **Settings → Games & Songs**: its row is red, and its hint gives the reason, such as a folder not found or no songs in it. Official libraries are on the Arcade Releases, Wii / Wii U, and Nijiiro pages. Follow the restart prompt after changing libraries.

For TJA, verify the course declaration, positive BPM, and WAVE filename. Audio paths are relative to the chart and must remain inside the selected library. On Linux, filename case matters. Missing audio or an unsupported or incomplete chart keeps that song out of the catalog; the rest of the library still loads.

For osu!lazer or osu!stable, check the install was found (a green row) or select its folder, and check the beatmap is native osu!taiko. Close osu! while retrying the scan.

For Nijiiro, open **Settings → Games & Songs → Taiko Nijiiro** and run the import again: it says what is missing. See [Nijiiro](song-libraries#nijiiro). The usual reasons:

- **The data key doesn't open this dump:** check that you entered the whole key and that the dump is version 39.
- **The dump is an older version:** 0.4 and 0.8 can add their songs, but have no screens Waddamburo can use.
- **The dump is incomplete or can't be read:** the copy or download may not have finished. Copy the file again.
- **Not enough free space:** the message says how much is needed.

For Wii, select the extraction that contains **files**, **game-1/files**, or **DATA/files**. For Wii U, select the game's **[Game]** folder in the decrypted Cemu layout, not the update or DLC folder; DLC songs appear when the DLC folder sits next to it. A song with the same charts on several discs of one platform is listed once, from the newest disc.

## Audio crackles or a song stops

In **Settings → Sound → Advanced Audio**, raise the buffer for your output mode: **Audio Buffer** in Shared mode, **Exclusive Period** in Exclusive mode, or **ASIO Buffer** in ASIO mode. Choose **Apply Now** when leaving the settings. If Exclusive or ASIO keeps stuttering, return to Shared to check whether the device or driver is the cause.

No sound at all: check **Output Device** (an unplugged device falls back to the system default, and the game shows a notice), the ASIO driver and output pair, Master and Music volumes, and whether Mute in Background is active. In Exclusive mode, other programs are silent while the game runs; that is expected.

A warning that song audio could not keep up means the play was stopped; include the session log if it repeats.

For consistent early or late timing, use [Settings and timing](settings-and-timing). For one hit registering twice, check the drum and then try a small Drum Debounce value. Increasing debounce too far also suppresses valid fast hits.

## A background video does not show or stutters

Check [Background Video](settings-and-timing#background-videos) is not Off, that the file named by `BGMOVIE` is next to the chart (filename case matters on Linux and Android), and the log for a line starting with `Background video`: it says the size the video plays at, or why it was not played. If the video is out of time with the music, adjust the chart's `MOVIEOFFSET`.

If it stutters, set **Video Frame Rate** to 30, or use a smaller video (720p, H.264 MP4). Phones may not keep up with videos at all; turn them off there.

## Sign in or scores do not work

Confirm the server is configured and reachable, and that you accepted the current TaikOnline Rules. Generate a fresh code if the previous one expired. Check that the expected account is selected rather than Guest.

In Home mode, **Join with code** needs an account already signed in on that installation. In Arcade, the operator must configure a valid cabinet token; a Home login does not register a cabinet. Read [Home and Arcade modes](home-and-arcade).

Guest plays are not uploaded. Failed plays remain local. Auto Play, replays, practice, and a run that entered an editor do not create a normal ranked result. Closing the editor does not restore score saving for that run. Eligible offline plays for a remembered account can upload after reconnecting.

For room-specific failures, see [Accounts and online play](online-play). Check the current room code, password, both players' song/course availability, and the room banner's status.

## The editor is missing or a layout does not apply

**F8** requires a local single-player Home song. **Escape → Layouts** supports ordinary local one- or two-player Home songs on Green's and Nijiiro's screens; on Waddamburo's own, use **Settings → Skin**. Neither editor opens during Arcade, online matches, Dan courses, demos, or Waiwai.

One- and two-player layout selections are separate. Check the matching Layouts menu and choose **Use**. A chart's authored drawing effects normally replace a regular layout; 4:3 layouts have a special fitting rule. See [Layout editor](layout-editor).

For modcharts, check the selected course and the save filename in **File**. Import is not a save: press Ctrl+S afterwards. An existing player override can take precedence over a TJA's adjacent file. Reload saved effects only after deciding what to do with unsaved work.

## Performance and logs

Lower **Render Resolution** and turn **Upscale Textures** off first if drawing is slow. **Settings → Display → Performance → Record Performance** writes measurements until disabled or the game closes. **Run Benchmark** produces a longer report through its own restart workflow.

Session logs are in **waddamburo/logs/latest.log**; the previous session is **previous.log**. Include the game version, operating system, Home or Arcade mode, affected song library type, steps to reproduce, and relevant error text when opening an issue on the [Waddamburo issue tracker](https://github.com/LucaSilva-r/Waddamburo-public/issues).

Review logs before sharing them, and remove personal paths or account information. Do not attach original game files, commercial fonts, accounts.json, cabinet tokens, or your local score database to a public report.

## Back up before changing files

Close the game and copy the **waddamburo** folder somewhere private. **config.cfg** contains settings, **scores.db** contains local results, **accounts.json** contains remembered login data, **modcharts** contains saved effects and layouts, and **skins** the skins you installed or made. TJA effects may also live beside the chart, so include those files when backing up your own song projects.

Use **Stock layout** to disable a preset or **Reset layout → Save** to clear it. Avoid deleting the whole Waddamburo folder as a first troubleshooting step: that also removes accounts, local scores, and customisation.

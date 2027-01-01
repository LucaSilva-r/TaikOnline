Waddamburo comes without songs: you add your own. Each library gets its own folder in Song Select, with genre folders inside, and works with every frontend. If you use your own copy of Green, its songs are there too.

## Add a library

Open **Escape → Settings → Games & Songs**. The page is the same on every device and shows only what that device can use. Follow the restart prompt after a change so the game can scan the new selection. Keep the source files available while playing: adding a folder does not copy its library into Waddamburo.

| Row              | What to select                                                         | What appears                                       |
| ---------------- | ---------------------------------------------------------------------- | -------------------------------------------------- |
| Custom TJA Songs | Your TJA library folder (default **custom_songs**, next to Waddamburo)              | Supported TJA charts and their referenced audio    |
| osu!lazer Songs  | Your osu!lazer data folder; the default install is found by itself     | Native osu!taiko beatmaps                          |
| osu!stable Songs | Your osu! install (the folder with osu!.db); found by itself too       | Native osu!taiko beatmaps, as a library of its own |
| Add Songs        | Where the songs come from (see below)                                  | Their songs, in their own libraries                |

A green osu! row means the install was found automatically; Enter picks another folder. A red row means the library was left out at the last start; its hint gives the reason.

**Add Songs** asks where from:

- **From a zip, 7z or rar** unpacks TJA songs into your TJA library, on every device. A pack keeps its categories; a single song goes into **Added Songs**. Songs you already have are never written over.
- **Another Taiko Release** (PC and Switch) accepts the folder of any official game and files it on the right page: **Arcade Releases**, **Wii / Wii U**, or **Nijiiro**. Each page lists its folders; Enter removes one.
- **From a PC** copies whole libraries from a paired PC and keeps them the same: see [Sync songs from your PC](phones-and-switch#sync-songs-from-your-pc).

In Arcade mode only the game's own songs show, as on a cabinet, unless the operator turns on **Games & Songs → Other Libraries**.

The first start after adding a large library takes longer while the song cache is built. Later starts reuse it, and the game checks the libraries for changes in the background after starting.

## Organise TJA songs

The default custom library is **custom_songs**, next to Waddamburo. You can create subfolders for categories:

```text
custom_songs/
  My songs/
    Example/
      Example.tja
      Example.ogg
```

The TJA should reference its audio with a relative path, such as `WAVE:Example.ogg`. Both the chart and audio must stay inside the selected library. For nested charts, the first folder below the library root becomes the category. Root-level charts use their GENRE header, or Uncategorized.

UTF-8, UTF-16 with a byte-order mark, and Shift-JIS charts are supported. Files sharing the same audio can be grouped as one song with several difficulties. A malformed chart or missing WAVE file keeps that song out of the browser, not the whole library; see [Troubleshooting](troubleshooting).

TJA compatibility varies by command and simulator extension. Do not assume every gimmick from another simulator behaves identically. Effects authored in Waddamburo can be stored beside a TJA in a `.wddmod` file; see [Modchart editor](modchart-editor).

## Background videos

A chart can play a video behind the lane. Waddamburo reads TJA's `BGMOVIE` (as TJAPlayer3 and OpenTaiko do) and osu! beatmaps' video event, so osu! maps with a video play it with no setup. Most video formats osu! maps use work (MP4/H.264, AVI, FLV, WMV, MPEG, MKV...).

In a TJA, put the video in the chart's folder and add, before the first `COURSE:`:

```text
BGMOVIE:video.mp4
MOVIEOFFSET:0.5
```

| Header | What it does |
| --- | --- |
| `BGMOVIE:file` | The video file, next to the chart. |
| `MOVIEOFFSET:seconds` | Starts the video that many seconds after the song's audio; negative starts it before. Use it to line the video up with the music. |
| `BGMOVIEBLEND:luma` or `BGMOVIEBLEND:luma,curve` | **Luma key**, for videos of light on black, such as hologram concert videos: black becomes see-through, bright parts stay solid, dark parts are partly see-through, so the game's backgrounds show around the figure. The curve (8 by default) sets how solid dark parts stay: bigger keeps dark clothing and hair more solid, smaller makes more of the dark see-through. |
| `BGMOVIEKEY:RRGGBB` or `BGMOVIEKEY:RRGGBB,tolerance` | **Colour key** (green screen): that colour becomes see-through where it joins the edge of the picture, so the same colour inside the figure stays. The tolerance (60 by default) is how far from the colour still counts as background: raise it if a fringe of background remains, lower it if parts of the figure disappear. Example: `BGMOVIEKEY:00FF00,80`. |
| `BGMOVIEBLEND:add` | Adds the video's light onto the backgrounds (light on black). Simple, but it washes out over bright backgrounds (Go-Go time, a full gauge); the luma key usually looks better. |
| `BGMOVIERECT:x,y,width,height` | Places the whole video in that box, in 1280×720 screen pixels. Without it the video fills the screen. |

The luma key, colour key and `add` hide the dancers, whose place the video takes. For a hologram on black, the luma key is the best choice; use the colour key for a real green (or blue) screen. With a key, the backgrounds keep animating around the video, Go-Go time included.

`BGMOVIERECT` lets you size and place the video. Some useful boxes:

| Box | Where |
| --- | --- |
| `0,0,1280,720` | The whole screen |
| `309,348,662,372` | The 16:9 area below Player 1's lane, between the drum and the screen's right edge |

A complete hologram example:

```text
TITLE:World is Mine
WAVE:World is Mine.ogg
BGMOVIE:hologram.mp4
BGMOVIEBLEND:luma,8
BGMOVIERECT:309,348,662,372
MOVIEOFFSET:0
```

Players choose how videos show in **Background Video**, under **Settings → Gameplay** (Waddamburo's own skin) or **Settings → Gameplay visuals** (Green and Nijiiro):

| Setting | What it does |
| --- | --- |
| Background Video | **On**: over the backgrounds, the whole 16:9 screen. **Under the lane** (single player): only the area below the lane, so the top keeps the game's own animations. **Off**: no videos. A chart's `BGMOVIERECT` box applies in both On modes. |
| Scaling | How a video that is not 16:9 fills the screen: Cover, Fit or Stretch. |
| Bottom lane, lane and UI opacity | Solo songs with a full-screen video: moves the lane to the bottom and makes its background and the score display see-through. Notes and judgements stay visible. |
| Video Dim | Darkens the video so the notes stay easy to read (20% by default). |
| Video Frame Rate | The most frames a second a video shows: 30 (default) halves the decoding work, for slower devices; 60 for smooth video on a fast PC. |

Big videos cost CPU. For charts you share, 720p or 1080p at 30 or 60 fps in H.264 (MP4) plays well on PCs and the Switch; phones may need videos off. OpenTaiko's switching `BGA` videos and `BGIMAGE` are not read.

## Lyrics

A TJA with `#LYRIC` lines, or with a lyrics file (`.lrc`) next to it, shows its lyrics while the song plays. Turn them on or off, and change their place, size, outline colour and background, on the **Lyrics** page beside **Background Video** in the settings. A sample line shows the look as you change it.

## Browse osu! songs

osu!lazer and osu!stable are separate libraries. Only native osu!taiko beatmaps are listed; standard, catch, and mania maps are left out. Close osu! while troubleshooting a scan so its library is not changing underneath it.

Waddamburo uses Easy, Normal, Hard, and Oni as slots for osu! difficulties in star order. A set shows as one song; when it has more than four charts, you page through them on the course select. Those slot names do not turn the beatmaps into the equivalent arcade difficulties: osu! charts use Oni judgement windows regardless of the displayed slot.

The library's **Group** and **Sort** folders change how songs are organised: open one and pick a grouping (or a sort order) from the folder, like a dan series. Collections are available as a grouping option.

## Other arcade releases

Use your own legitimately obtained files. Select another Gen3 release's game data: its game folder, USRDIR, or USRDIR/data. Its songs join the game's own library, and your frontend still supplies the screens. When several releases have a song, the newest release's version is the one listed and played.

## Nijiiro

Waddamburo can use the songs of your own copy of Nijiiro, its screens, or both. Green is not needed. The songs get their own **Nijiiro** library.

**Version 39** has the screens Waddamburo needs. Older versions, such as 0.4 and 0.8, can only add their songs. Later versions may miss songs or screens.

### Import it

1. Open **Settings → Games & Songs → Taiko Nijiiro**. The game restarts into the import.
2. Choose your own dump (or take it [from your PC](#from-your-pc)):
   - **On a PC**, the unpacked folder, the one with **Data** inside. It is used where it is and never changed, so keep it there.
   - **On Android, iPhone or iPad**, one zip, 7z or rar file. Don't extract it first. Waddamburo makes its own copy: about 2 GB, or 6 GB with the songs.
   - **On the Switch**, the unpacked folder on the SD card. It is used where it is.
3. If the dump is encrypted, enter its **Data key**: 64 characters, pasted or typed. The **Chart key** is only needed for the game's songs. Waddamburo has no keys to give and can't help you find them.
4. Choose what to add. **Use its screens** switches to Nijiiro's menus and gameplay. **Add the game's songs** is off at first; without it you play your own TJA and osu! songs on Nijiiro's screens.
5. Choose **Start the import** and keep Waddamburo open. On a phone it can take ten minutes or more.

The import checks that everything is there before it changes anything. If something is missing, damaged or locked, it says what, and the game stays as it was. If you cancel, the next try continues with the same file.

On a phone, the last page offers to **delete the dump** to free the space. You need the file again to import again or to add the songs later.

### From your PC

If Nijiiro already runs on your PC, your phone, Switch or another PC can take it from there. There is no key to type.

1. Keep Waddamburo open on the PC. Both devices need the same version of Waddamburo and the same network.
2. On the other device, open **Settings → Games & Songs → Taiko Nijiiro** and set **Take it from** to **From a PC**. If no PC is paired yet, it shows a code: on the PC, choose **Settings → Network → Devices → Add a Device** and enter it.
3. Choose its screens, its songs, or both, and start the import.

It copies the same files as an import from a dump and makes the same checks. If the connection breaks off, start again: what is already copied stays. The device then has its own copy and no longer needs the PC.

### Afterwards

Switch screens at any time in **Settings → General → Frontend**. On Nijiiro's screens, Song Select lists your other libraries in folders of their own. **Settings → Games & Songs → Nijiiro Songs** hides or shows the game's own songs.

If you have several installations on a PC, add the others with **Settings → Games & Songs → Add Songs → Another Taiko Release**. They merge into one library, the newest version of a song first, and older ones fill in what the newest lacks.

Nijiiro's music needs no extra programs: earlier versions of Waddamburo asked for vgmstream-cli, which you can delete.

## Wii and Wii U

The Wii and Wii U releases each get their own library, **WII** and **WII U**, with genre folders inside. All five Wii releases (the 2008 disc, ドドーンと2代目!, みんなでパーティ☆3代目!, 決定版, and 超ごうか版) and all three Wii U releases (Wii Uば～じょん!, 特盛り!, and あつめて★ともだち大作戦!) are supported. Their music needs no extra programs.

**Wii:** extract the disc you own and select the extraction's folder. Any of these layouts works:

- the disc's **files** folder itself,
- a wit or nkit extraction, which has **game-1/files**,
- a Dolphin extraction (right-click the game → Properties → Filesystem → right-click the disc → Extract Entire Disc), which has **DATA/files**.

**Wii U:** select the game's folder in the decrypted layout Cemu uses, with **code**, **content**, and **meta** inside. Raw encrypted downloads (`.app` and `.tmd` files) cannot be read. The game's update and DLC songs are picked up automatically when they sit next to the game folder, or in Cemu's own **mlc01/usr/title** folders. Add only the game itself, not the update or DLC folders.

The Wii and Wii U libraries have a **Group** folder: **Genre** (the default) shows genre folders, **Game** a folder for each disc.

When several discs of one platform have a song with the same charts, it is listed once, from the newest disc. When they chart it differently, it is listed once per disc, with the release in its title, such as "(Wii Ketteiban)". A song on both a Wii and a Wii U disc appears in both libraries. A Wii ura song, marked （裏）, is a song of its own, as on the disc.

Wii and Wii U scores are official on TaikOnline. Where a Wii or Wii U chart is identical to the arcade one, it shares the arcade chart's leaderboard; where it differs, the song's page lets you switch to that version. In a search folder, Wii and Wii U songs use the white board style so you can tell where they come from.

## Find a song or difficulty

Press **Tab** in Song Select, type words from a title, subtitle, artist, or mapper, and press Enter. Results appear in a search folder. Escape closes the search field.

Page Up and Page Down skip ten songs inside a folder. **Select by difficulty** lists songs by course and stars, and remembers your last choice.

On Green, **Settings → Gameplay → Song Select** has more options. Turn on **Show Oni** to display Oni immediately; with it off, reveal Oni with repeated right-rim hits as in the arcade flow. **Random Song Spine** adds a spine that picks a random song each time you open it.

Scores follow the selected chart and course. A changed chart can have a different score history even when its title is unchanged.

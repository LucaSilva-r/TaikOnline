Waddamburo is a free, open-source drum rhythm game with its own engine and its own look. It runs on Windows, Linux, Mac, Android, iPhone and iPad and, as homebrew, the Nintendo Switch. **You need no other game to play it:** add your own TJA charts or osu! maps and start.

If you own a copy of Taiko no Tatsujin Green Ver. or Nijiiro Ver., Waddamburo can also use its screens and songs. That is optional, and no game data is included.

## Download

Get the file for your device from [Waddamburo releases](https://github.com/LucaSilva-r/Waddamburo-public/releases):

| You play on | Download |
| --- | --- |
| Windows | **Waddamburo.exe** |
| Windows on Arm | **Waddamburo-arm64.exe** |
| Linux | **Waddamburo-x86_64.AppImage** |
| Linux on Arm (64-bit) | **Waddamburo-aarch64.AppImage** |
| Mac (Apple Silicon, macOS 14 or later) | **Waddamburo-macos-arm64.zip** |
| Android | **Waddamburo.apk** |
| iPhone or iPad (iOS 15 or later, sideloaded) | **Waddamburo.ipa** |
| Nintendo Switch (homebrew) | **Waddamburo.nro** |

The release's **Waddamburo.sources-and-licenses.zip** holds licenses, sources and native libraries; players don't need it. For Android, iPhone, iPad and the Switch, follow [Phones and Nintendo Switch](phones-and-switch).

## Install and play on a PC

1. Put Waddamburo in an empty folder and start it.
2. Open **Escape → Settings → Games & Songs** and choose your songs: a TJA folder, or your osu! install. See [Songs and libraries](song-libraries).
3. Hit a drum key to start, choose **Guest** or your account, and confirm with a centre hit. Use the rims to browse and a centre hit to select a song and difficulty.

The default Player 1 keys are **D / F / J / K**: rim, centre, centre, rim. Arrow keys, Enter and the mouse also work in menus. See [Controls and drums](controls) for remapping and two-player setup.

On **Linux**, allow the AppImage to run as a program in your file manager's permissions, or run these commands in its folder. **Settings → General → Desktop Entry** adds it to your applications menu.

```sh
chmod +x Waddamburo-x86_64.AppImage
./Waddamburo-x86_64.AppImage
```

On a **Mac**, unzip the app. The first time, right-click it and choose **Open**, since it isn't notarised by Apple.

## Choose the screens

**Settings → General → Frontend** chooses what the game looks like:

| Frontend | What you need |
| --- | --- |
| **Waddamburo** | Nothing. Waddamburo's own screens, with [skins](skins) |
| **Taiko Green** | Your own copy of Green Ver. (2019) |
| **Taiko Nijiiro** | Your own copy of Nijiiro Ver. |

Switching restarts the game. Your songs, scores and account stay the same. The game skins show the Waddamburo version in a corner: they are not the original games.

## Optional: use your own copy of Green

You need your own legitimately obtained copy of **Taiko no Tatsujin Green Ver.** Other Gen3 versions are unverified as the base game; adding [another release's songs](song-libraries#other-arcade-releases) is a separate feature.

- **From a dump:** choose **Settings → Games & Songs → Taiko Green** and pick the dump (.zip, .7z or .rar), or all of its `DATA*.BIN` update packages at once. Waddamburo takes only the files it needs. Don't extract the dump first.
- **From an extracted game:** put Waddamburo in the game's **USRDIR** folder, beside **data**, and start it there.

Waddamburo draws titles with its bundled font. To use the original title font on Green's screens, place your legitimately obtained **DFPKanTeiRyu-XB** at **data/font/font.ttf** in Green's folder and restart.

For Nijiiro, see [Songs and libraries](song-libraries#nijiiro).

## Home and Arcade

**Home** is the normal mode: free play, pause and restart, local accounts, all your song libraries, and editing tools. Choose Guest to play without signing in, or follow [Accounts and online play](online-play) to save scores to TaikOnline.

**Arcade** is the cabinet mode, with credits, a service menu, and a different login. It needs Green's or Nijiiro's screens. Read [Home and Arcade modes](home-and-arcade) before switching.

## Your files

Waddamburo keeps your files next to itself:

```text
Waddamburo.exe
waddamburo/      settings, accounts, scores, layouts, skins, logs
custom_songs/    your TJA songs (make it if you want to use it)
Green/           only if you import your own copy of Green
```

If Waddamburo is inside Green's USRDIR, the first two are there too, beside **data**. If its folder can't be written to, such as Program Files, they are in `%LOCALAPPDATA%\Waddamburo`. On a Mac they are always in `~/Library/Application Support/Waddamburo`: in Finder, choose **Go → Go to Folder** and paste that path. Phones and the Switch have [their own places](phones-and-switch).

Take these folders along when you move Waddamburo. Close the game before copying **waddamburo** for a backup; remembered account files contain login information, so keep backups private.

**Coming from v0.39.0 or earlier:** `waddamburo` and `custom_songs` used to be inside the `Green` folder. The first start moves them out. Nothing is overwritten.

## Updates

On Windows and Linux, Waddamburo checks for updates at startup and can download and restart into a newer release. Without a connection, the game starts normally. To disable this, close the game and set `auto_update = false` in `waddamburo/config.cfg`.

On other devices, download the new file yourself and replace the old one; your files stay.

**On a Mac, updating from v0.39.0 or earlier:** save your files before you replace the app, because they can be inside it. Right-click the old **Waddamburo.app**, choose **Show Package Contents**, and open **Contents/MacOS**. If there is a **Green** folder, copy it to `~/Library/Application Support/Waddamburo`. You only need to do this once.

For source builds and contributions, use the [build and development guide](https://github.com/LucaSilva-r/Waddamburo-public/blob/master/BUILDING.md).

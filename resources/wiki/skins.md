A skin is the look of Waddamburo's own screens: menus, Song Select, gameplay and results. You can switch between skins, change their options, install skins made by others, and make your own.

Skins belong to the **Waddamburo** frontend (**Settings → General → Frontend**). Green and Nijiiro use their own screens; Green has its own [gameplay visuals](settings-and-timing#greens-gameplay-visuals) and [layouts](layout-editor).

## Choose a skin

Open **Escape → Settings → Skin** and pick one. The game restarts into it. **Drumhead** is the default. A skin made for another version of Waddamburo is marked **(other version)** and can't be chosen.

If a chosen skin is missing or broken, the game says so and starts with the default skin.

## Skin options

The same page holds the skin's own options. Waddamburo's skin has:

- **Screen shape:** fit the window, 4:3 in songs only, or 4:3 everywhere.
- Switches for the effects that can distract on dense charts: note animation, notes flying to the gauge, Go-Go effects, combo announcements, points scored, the soul gauge, judgement counts, and the drum animation.
- How a hit's judgement shows: glow and word, word only, or nothing.

Most apply from the next song. Other skins can have other options.

## Install a skin

1. Close the game.
2. Extract the skin so that **USRDIR/waddamburo/skins/(folder name)/skin.json** exists. If the zip has one folder inside another, move the inner one.
3. Start the game and choose it in **Settings → Skin**.

Skins contain scripts that run inside the game. Install skins from people you trust.

## Make your own skin

On a PC, press **F7** in the Waddamburo frontend. The skin editor opens on the skin you are using, with a muted game beside it that shows your changes as you save.

1. Choose **New skin…**, and enter a name and author.
2. Start from **Starter**, a plain paper style made to be changed, or from a copy of **Drumhead**.
3. Open **Components**, pick a screen such as `song_select/song_select`, and change its fields, pictures or script.
4. Open the **Problems** tab and fix the errors it lists.
5. Choose **File → Export skin (zip)** to share it.

Colours live in the skin's `theme.json`, so changing that file recolours the whole skin. Pictures are PNG or SVG, and scripts are ActionScript 2.

The [skin author guide](https://github.com/LucaSilva-r/waddamburo-starter-skin) covers the files, scripts, shaders and the VS Code extension.

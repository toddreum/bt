# BirdTurds v44.3.101 - FULL ISSUES LIST FOR COPILOT

## THE QUESTION:
Why can't this game just work flawlessly? We've been fixing bugs for days and new ones keep appearing. Please review the ENTIRE codebase and identify ALL issues at once, not one at a time.

---

## CRITICAL CRASHES THAT KEEP HAPPENING

### 1. Game Crashes When Shooting Trucks/Tractors
**Error:** `Cannot read properties of undefined (reading 'width')`

**What happens:** Player shoots speeding truck or tractor, game freezes/crashes

**Attempted fixes:**
- Added `if (truck.preFX && typeof truck.preFX.clear === 'function')` checks
- Added try/catch around preFX operations
- Added `if (!truck.texture || !truck.texture.key) return` checks
- Added `tiresDestroyed` flag to prevent double-hits

**Still crashing.** Need to find the REAL root cause.

---

## AUDIO/VOICE ISSUES

### 2. ElevenLabs TTS Voices Not Playing
**Affected:**
- Tractor drivers (good farmer, bad driver)
- Truck drivers (garbage truck, speeding truck)
- Hunter "Got ya [name]!" when killing woke birds
- Scripture readings
- Joke announcements

**Code paths that should work:**
```javascript
// Truck voices
speakAsGarbageTruck() -> fetch('/api/tts.php') -> play blob
speakAsSpeedingTruck() -> fetch('/api/tts.php') -> play blob

// Character voices  
speakAsCharacter() -> processVoiceQueue() -> fetch('/api/tts.php')
speakNPC('farmer') or speakNPC('badTractor')
```

**TTS API:** `/api/tts.php` - proxies to ElevenLabs

**CORS fix applied:** Now accepts birdturds.com, www.birdturds.com, localhost

**Still not working.** Browser console shows no errors but no audio plays.

### 3. Level Music Not Playing
**Console shows:**
```
🎵 Music not found for level 0, trying fallback...
🔇 No music available for level 0
```

**Code loads music files but `this.sound.add()` returns false/null**

---

## ANIMATION/MOVEMENT ISSUES

### 4. Characters Still Jerky (Herky-Jerky Movement)
**Attempted fix:** Removed `* 60` multiplier from velocity calculations

**Current pattern:**
```javascript
if (Math.abs(entity.body.velocity.x - targetVx) > 0.5) {
    entity.body.setVelocityX(targetVx);
}
```

**Problem:** Still setting velocity every frame in update loop. Should we:
- Use tweens instead?
- Set velocity ONCE on spawn and only change on direction change?
- Use `Phaser.Math.Linear` for interpolation?

### 5. Border Invaders Movement
- Still appearing jerky
- Bobbing removed but something still off

---

## SHOP/PAYMENT ISSUES

### 6. Shop Buttons Don't Work (index.html modal)
**URL in screenshot:** `https://birdturds.com` (main shop modal)

**Buttons call:** `buyPack(key)` which:
1. Fetches `/create-embedded-checkout.php`
2. Gets Stripe clientSecret
3. Mounts embedded checkout

**No errors visible** but nothing happens on click.

### 7. GermProof Button Doesn't Open New Window
**Should:** `<a href="https://germproof.com/..." target="_blank">`
**Does:** Nothing

---

## SPRITE/VISUAL ISSUES

### 8. Tractors Were Wrong Scale
**Fixed in v44.3.101:**
- Was: scale 3.2 (way too big, blurry)
- Now: scale 0.45 with 256x256 HD sprites

### 9. Rabbit Was Huge
**Fixed:** Scale 0.12 → 0.06

### 10. Garbage Truck Was Tiny
**Fixed:** Scale 0.65 → 0.85

---

## MISSING FEATURES

### 11. Scripture Posts Not Appearing
**System loaded:** "Comic Voices System loaded - 280+ unique jokes"
**But:** Never see them during gameplay

### 12. Dad Jokes Not Appearing
**Same issue** - loaded but not triggered

### 13. Rabbi Not Spawning
**Should spawn in:** Lake, Swamp, Town, Beach, Suburbs, Christmas, Forest, Mountain, WhiteHouse
**NPC timer:** 40 seconds between spawns

### 14. Muslim Parachutists Not Spawning
**Should spawn from:** Jihadist planes (25% of regular planes, green tint)
**Function:** `spawnTerroristFromPlane()`

---

## NEWS PAGE ISSUES

### 15. News Page Shows No Articles
**URL:** `/news.html`
**API:** `/api/news.php`
**Symptom:** Auto-refreshes but empty

**Debug mode:** `/api/news.php?debug=1` should show diagnostics

---

## MULTIPLAYER ISSUES

### 16. Multiplayer Modal Fixed But No Actual Sync
**Button now shows modal** (fixed)
**But:** No Firebase realtime sync implemented for actual multiplayer gameplay

---

## CODE ARCHITECTURE CONCERNS

### Why Do Bugs Keep Appearing?

1. **game.js is 1MB+** - Too large, hard to maintain
2. **No TypeScript** - No type checking catches errors
3. **Mixed patterns** - Some entities use velocity, some use position updates
4. **Callbacks everywhere** - Hard to track execution flow
5. **No unit tests** - Can't verify fixes don't break other things

---

## SPECIFIC CODE LOCATIONS

| Issue | File | Line (approx) |
|-------|------|---------------|
| Truck hit crash | js/game.js | 19047 |
| TTS speak | js/game.js | 6100-6200 |
| Bird velocity | js/game.js | 19945 |
| Tractor spawn | js/game.js | 16650 |
| Music play | js/game.js | 10538 |
| Shop buyPack | index.html | 4489 |
| News fetch | api/news.php | entire file |

---

## WHAT WE NEED FROM COPILOT

1. **Root cause analysis** - Why do crashes keep happening despite safety checks?

2. **Audio pipeline review** - Why does TTS fetch succeed but audio doesn't play?

3. **Animation best practices** - What's the correct Phaser 3 pattern for smooth movement?

4. **Full code audit** - Are there obvious bugs we're missing?

5. **Architecture suggestions** - How to make this maintainable?

---

## FILES INCLUDED

- `js/game.js` - Main game (1MB+)
- `api/tts.php` - ElevenLabs proxy
- `api/news.php` - RSS aggregator
- `index.html` - Landing page with shop
- `play.html` - Game page
- `shop.html` - Standalone shop
- `sprites/vehicles/` - HD tractor sprites (256x256)

---

## TO TEST

1. Play game, shoot red tractor → crashes?
2. Play game, shoot speeding truck → crashes?
3. Open shop, click Buy Now → works?
4. Listen for voices when killing birds → audible?
5. Check console for any errors

---

## CONSOLE OUTPUT FROM LAST TEST

```
🚜 Spawned RED tractor at Y: 525 groundY: 525 scale: 3.2
🛞 RED TRACTOR HIT! Hits: 1 / 3
🛞 RED TRACTOR HIT! Hits: 2 / 3
🛞 RED TRACTOR HIT! Hits: 3 / 3
🛞 RED TRACTOR HIT! Hits: 4 / 3  <-- SHOULDN'T GO PAST 3!
🛞 RED TRACTOR HIT! Hits: 5 / 3
... continues to 9/3
🎮 Global Error: Script error.
Uncaught TypeError: Cannot read properties of undefined (reading 'width')
```

The `tiresDestroyed` flag should have stopped hits at 3, but it didn't.

---

Please review everything and give us a comprehensive fix, not piecemeal patches!

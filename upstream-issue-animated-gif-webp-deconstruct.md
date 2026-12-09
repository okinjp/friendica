# Upstream issue draft — animated GIF/WebP frame corruption (not yet submitted; submission timing is おき's call)

Repository: friendica/friendica
Title: **Animated GIF frames are corrupted on save when the frame disposal method is "background" (static parts of frames disappear); animated WebP can save as a 0-byte file**
Prepared fix branch (fork): `okinjp/friendica` branch `fix/animated-gif-webp-deconstruct`, based on `develop` (`bdbc099971`), single commit `360fb349bf`

---

## Summary

When Friendica saves an animated GIF through the Imagick path in `Friendica\Object\Image`, the stored animation is visibly corrupted if the GIF's frames use disposal method 2 ("restore to background colour") and parts of the canvas stay still between frames: frames lose their left or right side, the top of the picture is cut off flat, and some frames are reduced to a small fragment. The original file is fine; only the copy Friendica writes out is broken.

A GIF whose whole canvas moves in every frame does not show the problem, which presumably is why this went unnoticed: the corruption only appears where a frame has static areas.

The same code path also breaks animated WebP: with ImageMagick 6.9, saving an animated WebP through `Image` produces a 0-byte file.

## Environment

- Friendica 2026.08-rc and current `develop` (the two lines involved are identical in both; verified on the 2026.08-rc code in an isolated lab node, PHP 8.3, Imagick / ImageMagick 6.9.12)
- First noticed on a production node with a custom emoji GIF; reproduced in the lab with the same file and with synthetic GIFs

## Steps to reproduce

1. Take an animated GIF whose frames are full-canvas, use disposal method 2, and have static areas (the example we used: 299×173, 13 frames, 250 ms per frame).
2. Let Friendica store it through `Friendica\Object\Image` — for example as a custom emoji or a photo attachment on a node with Imagick installed (animated GIFs always take the Imagick path, see `Image::useImagick()`).
3. Compare the stored file frame by frame with the original (composite the frames first, e.g. with Imagick `coalesceImages()`, then compare pixels).

## Actual result

The stored frames are cropped to the area that differs from the previous frame, while disposal method 2 is kept. On playback each cropped frame therefore erases everything outside the difference area, and the static parts of the picture disappear. In our example, frame 1 lost its right side (stored width 264 instead of 299), frame 2 its left side (x offset 63), frames 8–12 had their top cut off (y offset 53–62), and frame 9 was stored as a 126×74 fragment only. After compositing, up to 44% of a frame's pixels differed from the original (maximum channel difference 255). The output file was also smaller than the original (136,958 vs 153,334 bytes) — the "saved" bytes are the missing picture.

A synthetic GIF (static ground, moving square, disposal 2) reproduced the same corruption on every frame after the first; a synthetic GIF where the whole canvas moves was stored correctly.

For animated WebP, `Image::asString()` returned an empty string (0-byte output) for a 6-frame test file, even though the same image coalesces and writes out fine when the step below is skipped.

## Root cause

`Image` coalesces the frames to full frames on load (`coalesceImages()` in `loadData()`), but both output methods then run the image through `deconstructImages()` again before writing it out:

- `Image::getImage()` — `$this->image = $this->image->deconstructImages();`
- `Image::asString()` — same line

`deconstructImages()` crops each frame to the bounding box of the differences against the previous frame. That is only safe if the disposal method is adjusted to match ("do not dispose" / "restore to previous"), but the original disposal method is left untouched. With disposal 2 the cropped frame is composited over a cleared canvas, so everything outside the difference box is erased — exactly the corruption described above.

For animated WebP, `deconstructImages()` on the coalesced frames yields an empty image with ImageMagick 6.9.12, so the saved file is 0 bytes.

## Proposed fix

Skip the `deconstructImages()` step when the output format is GIF or WebP, in both `getImage()` and `asString()`:

```php
if ($this->outputType !== IMAGETYPE_GIF && $this->outputType !== IMAGETYPE_WEBP) {
	$this->image = $this->image->deconstructImages();
}
```

This is safe because GIF and WebP only reach the Imagick path when the image is animated (`useImagick()` returns true for animated GIFs and animated WebPs, and for PNG output). The frames were already coalesced to full frames on load, so writing them out as they are keeps the animation intact. Static images keep the previous behaviour unchanged.

We also evaluated replacing `deconstructImages()` with `optimizeImageLayers()`, which repairs the GIF as well and produces a slightly smaller file (152,676 vs 153,047 bytes for the example above), but it has a trap: calling a save method twice on the same `Image` object (e.g. `getImage()` followed by `asString()`) makes the second call return a 0-byte result, and it does not fix animated WebP. Skipping the step for animated formats avoids both problems and is the smaller, easier-to-reason-about change.

A ready-made branch with this fix, based on current `develop`, is available at `okinjp/friendica` branch `fix/animated-gif-webp-deconstruct` (single commit, `src/Object/Image.php` only). Happy to turn it into a pull request if the approach looks right.

## Verification

All checks were done in an isolated lab node (Friendica 2026.08-rc, PHP 8.3, ImageMagick 6.9.12), passing files through `Friendica\Object\Image` directly and comparing composited frames pixel by pixel (a pixel counts as differing when any channel differs by more than 8):

- Example GIF (299×173, 13 frames, disposal 2): before the fix, frames differed by up to 44% of their pixels; after the fix, all 13 frames have 0 differing pixels (maximum channel difference 4, from palette re-quantisation). Output size 153,047 bytes vs the 153,334-byte original. Both `asString()` and `getImage()` paths, and repeated save calls on the same object, produce identical output.
- Synthetic GIFs (static areas / full-canvas motion, disposal 2): both stored with 0 differing pixels after the fix.
- Animated WebP (6 frames): previously 0 bytes; after the fix it saves with all 6 frames kept (1,910 bytes; differences are from lossy WebP re-encoding only).
- Static PNG (with transparency), JPEG and WebP: unchanged behaviour; JPEG and static WebP go through the GD path and produce byte-identical output, PNG is pixel-identical.
- Resize paths (`scaleDown(100)`, `scaleToSquare(80)`) on the example GIF: correct dimensions, animation intact after the fix (previously the corruption survived resizing as well).
- APNG is unaffected either way: Imagick reads only the first frame and it is stored as a static PNG, before and after (pre-existing behaviour, not addressed here).
- There are no existing unit tests for the `Image` class (`Util\ImagesTest` covers the utility class only), so no test suite changes were needed; happy to add a test if wanted.

## Relation to existing issues

This is related to, but narrower than, #9570 ("No processing of GIF by imagick"). That issue asks for GIFs not to be processed by ImageMagick at all, mainly for resource reasons. The fix proposed here does not go that far — resizing and format handling stay as they are — it only stops the one step that corrupts the frames, and it also covers the animated WebP case, which #9570 does not mention. If the broader "don't process GIFs" direction is preferred, this fix would still be a safe interim step, since it only removes a destructive operation.

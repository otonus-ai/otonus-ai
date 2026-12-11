"""Scene labels for party photos (dinner, dancing, stage, games, couples ...), so people can browse and
start a slideshow of one kind of photo. Uses the open CLIP model to match each picture to short scene
descriptions. It looks at the SCENE only: it never identifies, compares or remembers faces or people.
One photo can get two labels (a couple at dinner). Needs: pip install open_clip_torch (CPU torch is fine).
If the model can't load, it returns {} and the album is built without labels."""
import sys

# default set, for a friends / colleagues get-together. Other kinds of event (birthday, wedding ...) give
# their own set in album.json "labels": {"Cake cutting": ["..."], ...}.
# label -> descriptions of the scene (averaged); order = order of the buttons in the album
LABELS = {
    "Dinner": ["people eating dinner at a banquet table", "a plate of food at a party", "a buffet table with food", "friends sitting at a dinner table"],
    "Dancing": ["people dancing on a dance floor at a party", "a crowd dancing under party lights"],
    "Stage and speeches": ["a person speaking into a microphone", "a singer performing on stage with a microphone", "an emcee holding a microphone"],
    "Games": ["people playing a party game", "a party game with balloons", "people blindfolded playing a game"],
    "Group photos": ["a large group of people posing for a photo", "a big group photo at a party"],
    "Couples": ["a couple posing together for a photo", "a husband and wife standing together smiling"],
    "Friends": ["three or four friends posing together for a photo", "a few friends smiling at the camera"],
    "Kids": ["children at a party", "a little child smiling"],
    "Decorations": ["party decorations in an empty hall", "a decorated stage backdrop with no people", "a christmas tree and decorations"],
}
SECOND = 0.22   # a second label when the model is this sure about it too
KIDS = 0.35     # kids only when clearly a child photo
EMPTY = 0.8     # "nobody in the photo" only when the model is quite sure


def label_photos(paths, labels=None, log=print):
    """labels: {name: [scene descriptions]} for this kind of event (album.json "labels"); default = friends' party set."""
    labels = labels if isinstance(labels, dict) and labels else LABELS
    try:
        import torch, open_clip
        from PIL import Image
        model, _, pre = open_clip.create_model_and_transforms("ViT-B-32", pretrained="laion2b_s34b_b79k")
        tok = open_clip.get_tokenizer("ViT-B-32")
        model.eval()
    except Exception as e:  # no model: build without labels
        log(f"::warning title=Photo labels::skipped ({type(e).__name__}: {str(e)[:120]})")
        return {}
    names = list(labels)
    with torch.no_grad():
        t = []
        for n in names:
            f = model.encode_text(tok([f"a photo of {d}" for d in labels[n]]))
            f = f / f.norm(dim=-1, keepdim=True)
            m = f.mean(0)
            t.append(m / m.norm())
        T = torch.stack(t)
        # people or no people at all: "_empty" marks a photo with nobody in it (decorations, empty hall)
        E = model.encode_text(tok(["a photo of people at a party", "a photo of a person", "a photo of an empty decorated hall with no people", "a photo of party decorations with no people"]))
        E = E / E.norm(dim=-1, keepdim=True)
        out = {}
        for i in range(0, len(paths), 32):
            batch, keys = [], []
            for p in paths[i:i + 32]:
                try:
                    im = Image.open(p); im.draft("RGB", (448, 448)); batch.append(pre(im.convert("RGB"))); keys.append(p)
                except Exception:
                    pass
            if not batch:
                continue
            f = model.encode_image(torch.stack(batch))
            f = f / f.norm(dim=-1, keepdim=True)
            prob = (100.0 * f @ T.T).softmax(dim=-1)
            pe = (100.0 * f @ E.T).softmax(dim=-1)
            empty = (pe[:, 2] + pe[:, 3]).tolist()
            for k, pr, em in zip(keys, prob.tolist(), empty):
                order = sorted(range(len(names)), key=lambda j: -pr[j])
                tags = [names[order[0]]]
                j = order[1]
                if pr[j] >= SECOND and not (names[j] == "Kids" and pr[j] < KIDS):
                    tags.append(names[j])
                if tags[0] == "Kids" and pr[order[0]] < KIDS:
                    tags = tags[1:] or [names[order[1]]]
                if em >= EMPTY:
                    tags.append("_empty")
                out[k] = tags
    counts = {}
    for tags in out.values():
        for x in tags:
            counts[x] = counts.get(x, 0) + 1
    names = names + ["_empty"]
    log("::notice title=Photo labels::" + ", ".join(f"{n} {counts.get(n, 0)}" for n in names))
    return out


if __name__ == "__main__":  # python3 labels.py photo1.jpg photo2.jpg ...
    for p, t in label_photos(sys.argv[1:]).items():
        print(p, "->", ", ".join(t))

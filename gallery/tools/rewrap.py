"""Lock already-built albums with a new password without anyone typing or seeing it (SURESH chose "one password,
the one in GALLERY_PW_2024"). The album keys never pass through GitHub in the clear:
  keypair            make a throwaway key pair; the private half is kept only in the private bucket
                     (otonus-originals/_private/rewrap.pem, via rclone in the workflow); prints the public half
  seal <pub> <key>   (Claude, offline) encrypt an album key (base64) for that public half -> one line
  apply <slug>=<sealed> ...   decrypt with the private half, lock each album key with $GALLERY_PASSWORD,
                     write public/gallery/<slug>/lock.json (same key, same heart: photos, hearts, shows unchanged)
  songkey <song> <out.tmp> <K file>   (Claude, offline) lock a song with a one-time key K (kept privately);
                     after keypair: seal <pub> <K file>, and apply takes song:<slug>:<file>=<that line>
"""
import base64, hashlib, json, os, secrets, sys

from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import padding, rsa
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

OAEP = padding.OAEP(mgf=padding.MGF1(hashes.SHA256()), algorithm=hashes.SHA256(), label=None)
b64 = lambda b: base64.b64encode(b).decode()
cmd = sys.argv[1]
if cmd == "keypair":
    k = rsa.generate_private_key(public_exponent=65537, key_size=3072)
    open(sys.argv[2], "wb").write(k.private_bytes(serialization.Encoding.PEM, serialization.PrivateFormat.PKCS8, serialization.NoEncryption()))
    pub = k.public_key().public_bytes(serialization.Encoding.DER, serialization.PublicFormat.SubjectPublicKeyInfo)
    print(f"::notice title=Rewrap public key::{b64(pub)}")
elif cmd == "seal":
    pub = serialization.load_der_public_key(base64.b64decode(sys.argv[2]))
    print(b64(pub.encrypt(base64.b64decode(open(sys.argv[3]).read().strip()), OAEP)))
elif cmd == "songkey":
    K = secrets.token_bytes(32); n = secrets.token_bytes(12)
    open(sys.argv[3], "wb").write(n + AESGCM(K).encrypt(n, open(sys.argv[2], "rb").read(), None))
    open(sys.argv[4], "w").write(b64(K))   # private place only; later: seal <pub> <this file>
elif cmd == "apply":
    priv = serialization.load_pem_private_key(open(sys.argv[2], "rb").read(), password=None)
    # same as the build and the page: spaces trimmed, lower case (members can type it in any case)
    pw = os.environ["GALLERY_PASSWORD"].strip().lower().encode()
    for arg in sys.argv[3:]:
        slug, sealed = arg.split("=", 1)
        if slug.startswith("song:"):
            # song:<album slug>:<file>=<sealed K>: gallery/albums/<slug>/<file>.tmp is the song locked with a one-time
            # key K (Claude made it offline); lock it again with the album password as <file>.sealed (r2_album.py format)
            _, a, f = slug.split(":", 2)
            from urllib.parse import unquote
            f = unquote(f)  # the workflow splits its input on spaces, so a song name's spaces come as %20
            if not a.replace("-", "").isalnum() or "/" in f or f.startswith("."):
                sys.exit(f"bad song {slug!r}")
            K = priv.decrypt(base64.b64decode(sealed), OAEP)
            tmp = f"gallery/albums/{a}/{f}.tmp"; b = open(tmp, "rb").read()
            song = AESGCM(K).decrypt(b[:12], b[12:], None)
            k = hashlib.pbkdf2_hmac("sha256", pw, f"otonus-song:{a}".encode(), 310_000, 32); n = secrets.token_bytes(12)
            open(f"gallery/albums/{a}/{f}.sealed", "wb").write(n + AESGCM(k).encrypt(n, song, None)); os.remove(tmp)
            print(f"::notice title={a}::song {f} now opens with the GALLERY_PW_2024 password")
            continue
        if not slug.replace("-", "").isalnum():
            sys.exit(f"bad album name {slug!r}")
        key = priv.decrypt(base64.b64decode(sealed), OAEP)
        p = f"public/gallery/{slug}/lock.json"
        L = json.load(open(p))
        heart = hashlib.sha256(hashlib.sha256(key + b"otonus-hearts").hexdigest().encode()).hexdigest()
        if heart != L["heart"]:
            sys.exit(f"::error title={slug}::that key is not this album's key; nothing changed")
        salt = secrets.token_bytes(16)
        k = hashlib.pbkdf2_hmac("sha256", pw, salt, L["iter"], 32)
        n = secrets.token_bytes(12)
        L.update({"salt": b64(salt), "key": b64(n + AESGCM(k).encrypt(n, key, None))})
        json.dump(L, open(p, "w"))
        print(f"::notice title={slug}::now opens with the GALLERY_PW_2024 password (same photos, hearts and slideshows)")

"""One local Draw Things RPC per invocation. Input is private JSON on stdin, output is PNG."""
import io
import json
import secrets
import struct
import sys
from pathlib import Path

import grpc

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
import bridge_pb2 as wire

SERVICE = "/ImageGenerationService/"
ADDRESS = "127.0.0.1:7859"
FLUX = "flux_3_klein_q8p.ckpt"
MOSS = "moss_image_sft_q8p.ckpt"
MODELS = {m["id"]: m for m in json.loads((HERE.parent / "image-services.json").read_text())[
    "services"]["drawthings"]["models"]}


class InvalidMask(ValueError):
    pass


def channel():
    # Draw Things' published root applies only to this loopback connection.
    trust = grpc.ssl_channel_credentials((HERE / "root_ca.crt").read_bytes())
    return grpc.secure_channel(ADDRESS, trust, options=[
        ("grpc.enable_http_proxy", 0), ("grpc.enable_retries", 0),
        ("grpc.max_receive_message_length", 32 << 20), ("grpc.max_send_message_length", 64 << 20),
    ])


def probe(client):
    echo = client.unary_unary(SERVICE + "Echo", response_deserializer=wire.Reply.FromString)
    reply = echo(wire.Echo(name="Nibbly").SerializeToString(), timeout=1.5)
    return reply.message == "HELLO Nibbly" and not reply.shared_secret_missing


def installed_models(client, models):
    # Only query known presets and their dependencies. Model browsing stays off.
    required = {}
    for model in models:
        spec = MODELS[model]
        meta = spec.get("metadata")
        companions = [meta["text_encoder"], meta["autoencoder"]] if meta else spec["companions"]
        required[model] = {model, *companions}
    files = sorted(set().union(*required.values()))
    check = client.unary_unary(SERVICE + "FilesExist", response_deserializer=wire.FileStatus.FromString)
    status = check(wire.FileList(files=files).SerializeToString(), timeout=2)
    present = {name for name, exists in zip(status.files, status.existences) if exists}
    return [model for model, needed in required.items() if needed <= present]


def configuration(job, width, height):
    # Slot numbers from Libraries/DataModels/Sources/config.fbs (GenerationConfiguration).
    import flatbuffers
    builder = flatbuffers.Builder(512)
    name = builder.CreateString(job["model"])
    builder.StartObject(72)
    builder.PrependUint16Slot(1, width // 64, 0)
    builder.PrependUint16Slot(2, height // 64, 0)
    builder.PrependUint32Slot(3, secrets.randbits(32), 0)
    builder.PrependUint32Slot(4, job["steps"], 0)
    builder.PrependFloat32Slot(5, job["guidance_scale"], 0)
    builder.PrependFloat32Slot(6, job.get("strength", 1.0), 0)
    builder.PrependUOffsetTRelativeSlot(7, name, 0)
    builder.PrependInt8Slot(8, 16, 0)  # DDIM Trailing
    builder.PrependInt8Slot(17, 2, 0)  # Scale Alike
    builder.PrependUint32Slot(18, job.get("clip_skip", 1), 1)
    builder.PrependFloat32Slot(21, 1.5, 0)
    builder.PrependUint32Slot(46, 1, 14)
    builder.PrependFloat32Slot(49, 16 if job["model"] == FLUX else job["shift"], 1)
    builder.PrependBoolSlot(71, job.get("resolution_dependent_shift", False), True)
    builder.Finish(builder.EndObject())
    return bytes(builder.Output())


def tensor(image, mask=False):
    import numpy as np
    w, h = image.size
    # Draw Things/NNC: 68 byte header, then NCHW uint8 mask or NHWC half-float RGB.
    if mask:
        header = (0, 1, 1, 0x1000, 0, h, w, 0, 0)
        # NNC mask modes 1 (fill) and 3 (protect).
        data = np.where(np.asarray(image) > 0, 1, 3).astype("u1")
    else:
        header = (0, 1, 2, 0x20000, 0, 1, h, w, 3)
        data = (np.asarray(image, dtype=np.float32) / 127.5 - 1).astype("<f2")
    return struct.pack("<9I32x", *header) + data.tobytes()


def decode(blob, size):
    import numpy as np
    from PIL import Image
    codec, _, fmt, dtype, _, n, h, w, c = struct.unpack_from("<9I", blob)
    if (w, h) != size or (fmt, dtype, n, c) != (2, 0x20000, 1, 3):
        raise ValueError("unexpected output shape")
    if codec == 1012247:
        import fpzip
        data = fpzip.decompress(blob[68:], order="C")
    elif codec == 0:
        data = np.frombuffer(blob, offset=68, dtype="<f2")
    else:
        raise ValueError("unknown tensor codec")
    rgb = data.reshape(h, w, 3).astype(np.float32)
    if not np.isfinite(rgb).all():
        raise ValueError("invalid pixels")
    return Image.fromarray(np.clip((rgb + 1) * 127.5, 0, 255).round().astype("uint8"))


def load_image(path):
    from PIL import Image, ImageOps
    with Image.open(path, formats=("JPEG", "PNG", "WEBP")) as img:
        if img.width * img.height > 60_000_000 or max(img.size) > 12000:
            raise ValueError("oversized input")
        return ImageOps.exif_transpose(img).convert("RGBA")


def rgb(image):
    from PIL import Image
    base = Image.new("RGB", image.size, "white")
    base.paste(image, mask=image.getchannel("A"))
    return base


def region(size, bounds, with_reference):
    # Keep nearby texture and lighting for the sampler. Use a square crop if it fits.
    w, h = size
    x, y, right, bottom = bounds
    # A tight crop keeps a new subject near the selection, especially along an
    # edge. For retouching, leave more of the surrounding texture in view.
    context = 1.25 if with_reference else 2.4
    side = max(256, round(max(right - x, bottom - y) * context))
    left = max(0, min(w - side, (x + right - side) // 2))
    top = max(0, min(h - side, (y + bottom - side) // 2))
    return left, top, min(w, left + side), min(h, top + side)


def render(client, job):
    from PIL import Image, ImageOps
    size = (job["width"], job["height"])
    paths = job["references"]
    options = MODELS.get(job["model"], {}).get("grpc", {})
    if not options or len(paths) > options["maxReferences"] or (
            job.get("mask") and (not paths or not options["mask"])):
        raise ValueError("unsupported request")
    request = wire.Request(scale_factor=1, prompt=job["prompt"], user="Nibbly", device=2)
    # Downloadable presets may be absent from the app's built-in model catalog.
    # Only use metadata bundled with Nibbly, never a request-supplied override.
    metadata = MODELS[job["model"]].get("metadata")
    if metadata:
        request.override.models = json.dumps([metadata]).encode()
    if paths:
        original = load_image(paths[0])
        if job.get("mask"):
            with Image.open(job["mask"], formats=("PNG",)) as mask:
                if ("A" not in mask.getbands() or max(mask.size) > 2048 or
                        abs(mask.width * original.height - mask.height * original.width) > max(original.size)):
                    raise InvalidMask("wrong mask dimensions")
                selection = mask.getchannel("A").resize(original.size, Image.Resampling.NEAREST)
            bounds = selection.getbbox()
            if not bounds:
                raise InvalidMask("empty mask")
            crop = region(original.size, bounds, len(paths) > 1)
            patch = original.crop(crop)
            scale = (512 if job["preview"] else 1024) / max(patch.size)
            size = tuple(max(2, round(v * scale / 64)) * 64 for v in patch.size)
            request.mask = tensor(selection.crop(crop).resize(size, Image.Resampling.BOX), True)
            request.image = tensor(rgb(patch).resize(size, Image.Resampling.LANCZOS))
            job["strength"] = 0.65
        else:
            request.image = tensor(ImageOps.fit(rgb(original), size))
    if len(paths) > 1:
        hint = request.hints.add(hint_type="shuffle")
        for path in paths[1:]:
            ref = load_image(path)
            ref.thumbnail((768, 768))
            dims = tuple(max(2, round(v / 64)) * 64 for v in ref.size)
            hint.tensors.add(tensor=tensor(rgb(ref).resize(dims)), weight=1.0)
    request.configuration = configuration(job, *size)
    generate = client.unary_stream(SERVICE + "GenerateImage", response_deserializer=wire.Response.FromString)
    result = None
    for part in generate(request.SerializeToString(), timeout=job["timeout"]):
        if part.generated_images:
            result = decode(part.generated_images[0], size)
    if result is None:
        raise ValueError("missing output")
    if job.get("mask"):
        # Restore every pixel outside the actual brush stroke, including alpha.
        from PIL import ImageChops, ImageFilter
        mask = selection.crop(crop)
        # Feather inward only. Retain narrow brush strokes and anti-aliased edges.
        soft = mask.filter(ImageFilter.GaussianBlur(max(1, max(patch.size) / 80)))
        opacity = soft.point(lambda a: max(64, min(255, (a - 110) * 2)))
        original.paste(result.resize(patch.size, Image.Resampling.LANCZOS), crop,
                       ImageChops.multiply(mask, opacity))
        result = original
        # Do not publish GPS coordinates or other metadata carried by the source.
        result.info.pop("exif", None)
    buffer = io.BytesIO()
    result.save(buffer, "PNG", compress_level=3)
    return buffer.getvalue()


if __name__ == "__main__":
    try:
        with channel() as client:
            if sys.argv[1:] in (["--probe"], ["--inventory"]):
                if not probe(client):
                    sys.exit(2)
                print("ok" if sys.argv[1] == "--probe" else json.dumps(installed_models(client, MODELS)))
            else:
                job = json.load(sys.stdin)
                if job["model"] not in MODELS or not installed_models(client, [job["model"]]):
                    sys.exit(5)
                sys.stdout.buffer.write(render(client, job))
    except InvalidMask:
        sys.exit(4)
    except grpc.RpcError as exc:
        print(exc.code().name, file=sys.stderr)
        sys.exit(3 if exc.code() == grpc.StatusCode.DEADLINE_EXCEEDED else 2)
    except Exception as exc:
        print(type(exc).__name__, file=sys.stderr)
        sys.exit(2)

"""Offline protocol and compositing checks. Run with the optional Draw Things venv."""
import io
import json
import sys
import tempfile
from pathlib import Path

import numpy as np
from PIL import Image, ImageDraw

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'includes/ai/drawthings'))
import bridge

wire = bridge.wire
# Pin the nested field numbers to Draw Things' TensorAndWeight wire format.
assert wire.WeightedImage(tensor=b'x', weight=1).SerializeToString() == b'\x0a\x01x\x15\x00\x00\x80\x3f'


corner = (0, 100, 320, 420)
assert bridge.region((1024, 1024), corner, True) == (0, 60, 400, 460)
assert bridge.region((1024, 1024), corner, False) == (0, 0, 768, 768)


class FakeDrawThings:
    def unary_unary(self, name, response_deserializer):
        assert name == '/ImageGenerationService/FilesExist'

        def check(payload, timeout):
            files = list(wire.FileList.FromString(payload).files)
            assert len(files) == 3 and all(f.endswith('.ckpt') for f in files)
            flags = [True, True, not self.missing]
            return response_deserializer(wire.FileStatus(files=files, existences=flags).SerializeToString())
        return check

    def unary_stream(self, name, response_deserializer):
        assert name == '/ImageGenerationService/GenerateImage'

        def generate(payload, timeout):
            request = wire.Request.FromString(payload)
            assert request.prompt == 'fill' and request.configuration
            if request.override.models:
                metadata, = json.loads(request.override.models)
                assert metadata['file'] == 'minimax_h3_image_i4x.ckpt' and metadata['modifier'] == 'kontext'
                self.saw_metadata = True
            assert len(request.image) == 68 + 512 * 512 * 6
            assert len(request.mask) == 68 + 512 * 512
            assert set(request.mask[68:]) == {1, 3}
            hint, = request.hints
            assert hint.hint_type == 'shuffle' and len(hint.tensors) == 1
            assert hint.tensors[0].weight == 1 and hint.tensors[0].tensor
            pixels = bridge.tensor(Image.new('RGB', (512, 512), 'red'))
            yield response_deserializer(wire.Response(generated_images=[pixels]).SerializeToString())
        return generate


with tempfile.TemporaryDirectory() as tmp:
    source, ref, mask = [str(Path(tmp) / (key + '.png')) for key in ('source', 'ref', 'mask')]
    original = Image.new('RGBA', (1200, 800), (12, 34, 56, 128))
    original.save(source)
    Image.new('RGB', (512, 512), 'green').save(ref)
    selection = Image.new('RGBA', (600, 400))
    ImageDraw.Draw(selection).rectangle((535, 260, 599, 340), fill='white')
    selection.save(mask)
    job = dict(model=bridge.FLUX, width=512, height=512, references=[source, ref], mask=mask,
               prompt='fill', preview=True, steps=16, guidance_scale=1, timeout=1)
    client = FakeDrawThings()
    for model, spec in bridge.MODELS.items():
        client.missing = False
        assert bridge.installed_models(client, [model])
        client.missing = True
        assert not bridge.installed_models(client, [model])
        if spec['grpc']['maxReferences'] == 1:
            try:
                bridge.render(client, dict(job, model=model))
            except ValueError as exc:
                assert str(exc) == 'unsupported request'
            else:
                raise AssertionError('single-reference model accepted a second image')
    bridge.render(client, dict(job, model='minimax_h3_image_i4x.ckpt', shift=3))
    assert client.saw_metadata
    result = Image.open(io.BytesIO(bridge.render(client, job)))
    assert result.size == original.size and result.getpixel((1150, 600)) == (255, 0, 0, 255)
    protected = np.asarray(selection.getchannel('A').resize(original.size, Image.Resampling.NEAREST)) == 0
    assert np.array_equal(np.asarray(original)[protected], np.asarray(result)[protected])
    for dims in [(600, 400), (500, 300)]:
        Image.new('RGBA', dims).save(mask)
        try:
            bridge.render(FakeDrawThings(), job)
        except ValueError as exc:
            assert str(exc) in ('wrong mask dimensions', 'empty mask')
        else:
            raise AssertionError('invalid mask dispatched')
print('PASS gRPC reference fields, mask encoding, validation, original dimensions and protected RGBA')

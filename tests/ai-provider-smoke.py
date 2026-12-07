#!/usr/bin/env python3
"""Exercise Kie adapters against a loopback mock, without paid provider calls."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
import subprocess
import tempfile
from threading import Thread
from support import copy_core, write_json

requests = []
catalog_reads = []
catalog_response = {}


class Provider(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def send_json(self, value):
        body = json.dumps(value).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
        requests.append((self.path, body))
        if body.get("model") == "gpt-fixture-error":
            return self.send_json({"code": 422, "msg": "Unsupported fixture input"})
        if self.path in ("/codex/v1/responses", "/openai/v1/responses", "/grok/v1/responses"):
            if self.path == "/grok/v1/responses":
                assert body["text"]["format"]["schema"]["required"] == ["answer"]
            reply = json.dumps({"answer": "Grüße"}) if self.path == "/grok/v1/responses" else "Grüße"
            self.send_json({"output": [{"type": "message", "content": [{"type": "output_text", "text": reply}]}],
                            "usage": {"input_tokens": 10, "output_tokens": 3}})
        elif self.path == "/claude/v1/messages":
            self.send_json({"content": [{"type": "text", "text": "Grüße"}],
                            "usage": {"input_tokens": 10, "output_tokens": 3}})
        elif self.path.endswith("/v1/chat/completions"):
            self.send_json({"choices": [{"message": {"content": "Grüße"}}],
                            "usage": {"prompt_tokens": 10, "completion_tokens": 3}})
        elif self.path == "/api/v1/jobs/createTask":
            self.send_json({"code": 200, "data": {"taskId": "fixture"}})
        elif self.path == "/api/file-base64-upload":
            assert body["base64Data"].startswith("data:image/png;base64,")
            self.send_json({"data": {"fileUrl": "https://images.example/reference.png"}})
        else:
            self.send_error(404)

    def do_GET(self):
        if self.path == "/api/v1/models?taskType=Chat":
            catalog_reads.append(self.headers.get("Authorization"))
            return self.send_json(catalog_response)
        # Deliberately stop after task creation: this test checks the request
        # contract and failure propagation, not external image downloads.
        self.send_json({"code": 200, "data": {"state": "fail", "failMsg": "fixture-stop"}})


with tempfile.TemporaryDirectory(prefix="nibbly-provider-smoke-") as folder:
    root = copy_core(folder)
    server = ThreadingHTTPServer(("127.0.0.1", 0), Provider)
    thread = Thread(target=server.serve_forever, daemon=True)
    thread.start()
    prefix = "require 'includes/ai/ai-helper.php'; "

    def php(code):
        return subprocess.check_output(["php", "-r", prefix + code], cwd=root, text=True)

    try:
        rows = [
            {"model": "gpt-6-2-sol", "title": "GPT 6.2 Sol", "taskType": ["Chat"]},
            {"model": "gpt-image-2", "taskType": ["Image"]},
            {"model": "gemini-4-neon", "taskType": ["Chat"]},
            {"model": "gemini-4-neon-openai", "taskType": ["Chat"]},
            {"model": "gpt-5-5", "taskType": ["Chat"]},
            {"model": "gpt-6-2-sol", "title": "GPT 6.2 Sol", "taskType": ["Chat"]},
        ]
        catalog_response = {"code": 200, "data": {"models": rows}}
        port = server.server_port
        os.environ["NIBBLY_AGENT_TEST_NET"] = json.dumps({
            "imageBases": {"kieUpload": f"http://127.0.0.1:{port}"},
            "imageListBases": {"kie": f"http://catalog.kie.test:{port}"}, "ports": [port],
            "resolve": {"catalog.kie.test": ["93.184.216.34"]}, "connectMap": {"93.184.216.34": "127.0.0.1"},
        })
        cache = root / "content/ai-kie-models-cache.json"
        saved = "$s=nibblyAiDefaults(); $s['providerCredentials']['kie']['apiKey']='fixture'; "
        fresh = json.loads(php(saved + "echo json_encode(nibblyAiKieModels($s));"))
        models = fresh["textModels"]
        assert not fresh["cached"] and [m["id"] for m in models] == ["gemini-4-neon-openai", "gpt-6-2-sol"]
        cached = json.loads(php(saved + "echo json_encode(nibblyAiKieModels($s));"))
        assert cached["cached"] and catalog_reads == ["Bearer fixture"]
        catalog_response = {"code": 503, "msg": "Fixture outage"}
        stale = json.loads(php(saved + "echo json_encode(nibblyAiKieModels($s,true));"))
        assert len(catalog_reads) == 2
        assert stale["cached"] and stale["refreshError"] and stale["textModels"] == models
        assert "refreshError" not in json.loads(cache.read_text())
        assert php(saved + "$s['providerCredentials']['kie']['baseUrl']='https://example.org'; try {nibblyAiKieModels($s);} catch (RuntimeException $e) {echo 'no Kie key';}") == "no Kie key"
        settings = json.loads(php("echo json_encode(nibblyAiDefaults());"))
        settings.update(enabled=True, provider="kie", allowLocalProvider=True,
                        baseUrl=f"http://127.0.0.1:{server.server_port}", apiKey="fixture-key")
        settings["providerCredentials"]["kie"]["baseUrl"] = settings["baseUrl"]
        settings["providerCredentials"]["kie"]["apiKey"] = "fixture-key"
        for model, endpoint, cap in [
            ("gpt-5-6-luna", "/codex/v1/responses", "max_output_tokens"),
            ("gpt-6-2-sol", "/codex/v1/responses", "max_output_tokens"),
            ("gpt-5-2", "/gpt-5-2/v1/chat/completions", "max_tokens"),
            ("kimi-k3-1-pro", "/openai/v1/responses", "max_output_tokens"),
            ("deepseek-v4-1-flash", "/openai/v1/responses", "max_output_tokens"),
            ("grok-4-7", "/grok/v1/responses", "max_output_tokens"),
            ("claude-opus-5-5", "/claude/v1/messages", "max_tokens"),
            ("gemini-4-neon-openai", "/gemini-4-neon-openai/v1/chat/completions", "max_tokens"),
            ("gemini-3.1-pro", "/gemini-3.1-pro/v1/chat/completions", "max_tokens"),
            ("claude-sonnet-5", "/claude/v1/messages", "max_tokens"),
            ("gemini-3-5-flash", "/gemini-3-5-flash-openai/v1/chat/completions", "max_tokens"),
        ]:
            settings["chatModel"] = model
            write_json(root / "content/ai-settings.json", settings)
            before = len(requests)
            result = json.loads(php("$d=[]; $r=nibblyAiChatStream([['role'=>'user','content'=>'Hallo']], ['maxOutputTokens'=>80], function($v)use(&$d){$d[]=$v;}); echo json_encode([$r,$d]);"))
            assert result[0]["text"] == "Grüße" and result[1] == ["Grüße"]
            assert len(requests) == before + 1, "Streaming fallback made duplicate requests"
            assert requests[-1][0] == endpoint, requests[-1]
            assert requests[-1][1]["model"] == model
            assert requests[-1][1][cap] == 80, "Output cap missing"
        result = php("""nibblyAiKieChatRequest(nibblyAiLoadSettings(), ['model'=>'gpt-6-2-sol','messages'=>[
            ['role'=>'assistant','content'=>'Previous answer'],
            ['role'=>'user','content'=>[['type'=>'image_url','image_url'=>['url'=>'data:image/png;base64,abc']]]]]]);""")
        assert requests[-1][0] == "/codex/v1/responses"
        history = requests[-1][1]["input"]
        assert history[0]["content"][0]["type"] == "output_text"
        assert history[1]["content"][0]["image_url"] == "data:image/png;base64,abc"
        before = len(requests)
        rejected = php("try { nibblyAiKieChatRequest(nibblyAiLoadSettings(), ['model'=>'gpt-fixture-error']); } catch (NibblyAiProviderRejected $e) { echo $e->getMessage(); }")
        assert rejected == "Unsupported fixture input" and len(requests) == before + 1
        for size, ratio in [("1536x1024", "3:2"), ("1024x1536", "2:3")]:
            result = php("try { nibblyAiGenerateKieImages(nibblyAiLoadSettings(), ['model'=>'gpt-image-2', 'prompt'=>str_repeat('ä',3999).'€'.str_repeat('x',5000), 'size'=>'" + size + "','aspectRatio'=>'auto']); } catch(Throwable $e) { echo $e->getMessage(); }")
            assert result == "fixture-stop", result
            payload = requests[-1][1]["input"]
            assert payload["aspect_ratio"] == ratio, payload
            assert len(payload["prompt"]) == 8000 and payload["prompt"][3999] == "€"
        result = php("try { nibblyAiGenerateImage('Image fixture', ['model'=>'gpt-image-2-6/flare-text-to-image', 'imageScale'=>3840, 'quality'=>'high']); } catch(Throwable $e) { echo $e->getMessage(); }")
        assert result == "fixture-stop", result
        path, task = requests[-1]
        assert path == "/api/v1/jobs/createTask" and task["model"] == "gpt-image-2-6/flare-text-to-image", task
        assert task["input"]["resolution"] == "4K" and task["input"]["quality"] == "high", task
        php("imagepng(imagecreatetruecolor(32,32), 'reference.png');")
        for model, task_id, field, value in [
            ("gpt-image-2-6/flare-text-to-image", "gpt-image-2-6/flare-image-to-image", "input_urls", ["https://images.example/reference.png"]),
            ("qwen/image-edit", "qwen/image-edit", "image_url", "https://images.example/reference.png"),
        ]:
            before = len(requests)
            result = php("try { nibblyAiGenerateImage('Edit fixture', ['model'=>'" + model + "', 'referenceImagePath'=>'reference.png']); } catch(Throwable $e) { echo $e->getMessage(); }")
            assert result == "fixture-stop" and [p for p, _ in requests[before:]] == ["/api/file-base64-upload", "/api/v1/jobs/createTask"], result
            task = requests[-1][1]
            assert task["model"] == task_id and task["input"][field] == value, task
        before = len(requests)
        result = php("try { nibblyAiGenerateImage('Edit fixture', ['model'=>'qwen/image-edit']); } catch(Throwable $e) { echo $e->getMessage(); }")
        assert "reference image" in result and len(requests) == before, result
        before = len(requests)
        result = php("try { nibblyAiGenerateKieImages(nibblyAiLoadSettings(), ['prompt'=>\"\\xff\"]); } catch(Throwable $e) { echo $e->getMessage(); }")
        assert "UTF-8" in result and len(requests) == before, "Invalid UTF-8 reached provider"
        result = json.loads(php("echo json_encode(nibblyAiCleanMessages([['role'=>'user','content'=>str_repeat('ä',11999).'€end']]));"))
        assert result[0]["content"].endswith("€end"), "Chat truncated a Unicode character"
    finally:
        server.shutdown()
        server.server_close()
        thread.join()
print("PASS Kie routes, single-request streaming fallback, output caps, aspect ratios, UTF-8 and provider errors")

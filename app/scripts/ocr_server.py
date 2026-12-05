import contextlib
import json
import io
import logging
import os
import tempfile
import threading
from email import policy
from email.parser import BytesParser
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

os.environ["PADDLE_PDX_DISABLE_MODEL_SOURCE_CHECK"] = "True"
os.environ.setdefault("OMP_NUM_THREADS", "4")
os.environ.setdefault("OPENBLAS_NUM_THREADS", "4")

logging.getLogger("ppocr").setLevel(logging.ERROR)
logging.getLogger("paddle").setLevel(logging.ERROR)

try:
    from PIL import Image, ImageOps
    HAS_PIL = True
except ImportError:
    HAS_PIL = False

from paddleocr import PaddleOCR

print("Loading PaddleOCR models. Please wait...")
ocr = PaddleOCR(
    lang="en",
    text_detection_model_name="PP-OCRv4_mobile_det",
    text_recognition_model_name="en_PP-OCRv4_mobile_rec",
    use_doc_orientation_classify=False,
    use_doc_unwarping=False,
    use_textline_orientation=False,
    text_det_limit_side_len=1280,
    enable_mkldnn=False,
)
print("Models loaded! Server is ready.")

ocr_lock = threading.Lock()

# Allow up to 10 MB to support high-resolution mobile camera photos of Philippine IDs
MAX_REQUEST_BYTES = 10 * 1024 * 1024 + 64 * 1024
ALLOWED_SUFFIXES = {".jpg", ".jpeg", ".png", ".webp", ".bmp"}


def preprocess_image(image_bytes: bytes, suffix: str) -> str:
    """
    Save uploaded image to a temporary file, auto-correcting EXIF rotation
    and converting WEBP/BMP/RGBA into clean RGB PNG for consistent PaddleOCR accuracy.
    """
    if HAS_PIL:
        try:
            with Image.open(io.BytesIO(image_bytes)) as img:
                img = ImageOps.exif_transpose(img)
                if img.mode not in ("RGB", "L"):
                    img = img.convert("RGB")
                # Gently upscale small low-res ID photos for sharper small-font recognition
                w, h = img.size
                if max(w, h) < 1000:
                    scale = 1200.0 / float(max(w, h))
                    img = img.resize((int(w * scale), int(h * scale)), Image.Resampling.LANCZOS)
                with tempfile.NamedTemporaryFile(delete=False, suffix=".png") as temp_file:
                    img.save(temp_file.name, format="PNG")
                    return temp_file.name
        except Exception:
            logging.warning("PIL preprocessing failed; falling back to raw bytes.")

    safe_suffix = suffix if suffix in {".jpg", ".jpeg", ".png"} else ".png"
    with tempfile.NamedTemporaryFile(delete=False, suffix=safe_suffix) as temp_file:
        temp_file.write(image_bytes)
        return temp_file.name


def extract_ordered_lines(results) -> list[str]:
    """
    Extract OCR text lines sorted in natural top-to-bottom, left-to-right reading order
    whenever bounding boxes are available.
    """
    lines: list[str] = []
    if not results:
        return lines

    for result in results:
        texts = result.get("rec_texts", [])
        if not isinstance(texts, list):
            continue

        polys = result.get("dt_polys") or result.get("rec_polys") or result.get("rec_boxes")
        if polys is not None and len(polys) == len(texts):
            items = []
            for text, poly in zip(texts, polys):
                if not isinstance(text, str) or not text.strip():
                    continue
                try:
                    # Handle both 4-point polygons [[x,y],...] and [x1,y1,x2,y2] boxes
                    if hasattr(poly, "tolist"):
                        poly = poly.tolist()
                    if isinstance(poly[0], (list, tuple)):
                        xs = [float(pt[0]) for pt in poly]
                        ys = [float(pt[1]) for pt in poly]
                        min_x, min_y = min(xs), min(ys)
                    else:
                        min_x, min_y = float(poly[0]), float(poly[1])
                    # Bucket Y coordinate slightly (~18px) so slightly tilted lines stay ordered left-to-right
                    items.append((round(min_y / 18.0), min_x, text.strip()))
                except Exception:
                    items.append((999999, 0.0, text.strip()))
            items.sort(key=lambda item: (item[0], item[1]))
            lines.extend(item[2] for item in items)
        else:
            lines.extend(t.strip() for t in texts if isinstance(t, str) and t.strip())

    return lines


class OcrRequestHandler(BaseHTTPRequestHandler):
    def send_json(self, status_code, payload):
        body = json.dumps(payload).encode("utf-8")
        self.send_response(status_code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_POST(self):
        if self.path != "/scan":
            self.send_json(404, {"error": "Endpoint not found."})
            return

        try:
            content_length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            self.send_json(400, {"error": "Invalid content length."})
            return

        if content_length <= 0 or content_length > MAX_REQUEST_BYTES:
            self.send_json(413, {"error": "Request is empty or exceeds the 10 MB upload limit."})
            return

        content_type = self.headers.get("Content-Type", "")
        try:
            request_body = self.rfile.read(content_length)
            mime_message = BytesParser(policy=policy.default).parsebytes(
                f"Content-Type: {content_type}\r\nMIME-Version: 1.0\r\n\r\n".encode("ascii")
                + request_body
            )
        except (UnicodeEncodeError, ValueError):
            self.send_json(400, {"error": "Invalid multipart upload."})
            return

        image_part = next(
            (
                part for part in mime_message.iter_parts()
                if part.get_param("name", header="content-disposition") == "image"
            ),
            None,
        ) if mime_message.is_multipart() else None

        image_bytes = image_part.get_payload(decode=True) if image_part else None
        if not image_bytes:
            self.send_json(400, {"error": "No image file provided."})
            return

        filename = image_part.get_filename() or "upload.png"
        suffix = os.path.splitext(filename)[1].lower()
        if suffix not in ALLOWED_SUFFIXES:
            self.send_json(415, {"error": "Only JPG, JPEG, PNG, WEBP, and BMP images are supported."})
            return

        temp_path = None
        try:
            temp_path = preprocess_image(image_bytes, suffix)

            output = io.StringIO()
            with ocr_lock, contextlib.redirect_stdout(output):
                results = ocr.predict(temp_path)

            lines = extract_ordered_lines(results)
            self.send_json(200, {"text": lines})
        except Exception:
            logging.exception("OCR processing failed.")
            self.send_json(500, {"error": "OCR processing failed."})
        finally:
            if temp_path and os.path.exists(temp_path):
                os.remove(temp_path)


if __name__ == "__main__":
    server = ThreadingHTTPServer(("127.0.0.1", 5000), OcrRequestHandler)
    print("OCR service listening on http://127.0.0.1:5000")
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()

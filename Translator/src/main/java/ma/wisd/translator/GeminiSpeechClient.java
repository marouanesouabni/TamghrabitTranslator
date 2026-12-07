package ma.wisd.translator;

import jakarta.json.Json;
import jakarta.json.JsonException;
import jakarta.json.JsonObject;
import jakarta.json.JsonReader;
import jakarta.json.JsonString;
import jakarta.json.JsonValue;

import java.io.IOException;
import java.io.StringReader;
import java.net.URI;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.nio.ByteBuffer;
import java.nio.ByteOrder;
import java.nio.charset.StandardCharsets;
import java.time.Duration;
import java.util.Base64;

public class GeminiSpeechClient {

    private static final String BASE_URL =
            "https://generativelanguage.googleapis.com/v1beta/models/";
    private static final String MODEL =
            System.getenv().getOrDefault("GEMINI_TTS_MODEL", "gemini-2.5-flash-preview-tts");
    private static final String VOICE =
            System.getenv().getOrDefault("GEMINI_TTS_VOICE", "Kore");

    private static final int SAMPLE_RATE = 24000; // PCM 16 bits mono renvoyé par Gemini
    private static final int MAX_CHARS = 1500;

    private final HttpClient httpClient = HttpClient.newBuilder()
            .connectTimeout(Duration.ofSeconds(5))
            .build();

    public byte[] speak(String text, String apiKey) throws IOException, InterruptedException {
        String input = text.length() > MAX_CHARS ? text.substring(0, MAX_CHARS) : text;

        JsonObject body = Json.createObjectBuilder()
                .add("contents", Json.createArrayBuilder()
                        .add(Json.createObjectBuilder()
                                .add("parts", Json.createArrayBuilder()
                                        .add(Json.createObjectBuilder()
                                                .add("text", "Say in a natural Moroccan Arabic accent: " + input)))))
                .add("generationConfig", Json.createObjectBuilder()
                        .add("responseModalities", Json.createArrayBuilder().add("AUDIO"))
                        .add("speechConfig", Json.createObjectBuilder()
                                .add("voiceConfig", Json.createObjectBuilder()
                                        .add("prebuiltVoiceConfig", Json.createObjectBuilder()
                                                .add("voiceName", VOICE)))))
                .build();

        HttpRequest request = HttpRequest.newBuilder(URI.create(BASE_URL + MODEL + ":generateContent"))
                .timeout(Duration.ofSeconds(30))
                .header("Content-Type", "application/json")
                .header("x-goog-api-key", apiKey)
                .POST(HttpRequest.BodyPublishers.ofString(body.toString()))
                .build();

        HttpResponse<String> response = httpClient.send(request, HttpResponse.BodyHandlers.ofString());

        if (response.statusCode() != 200) {
            throw new IOException("Gemini TTS a répondu avec le statut HTTP "
                    + response.statusCode() + " : " + extractError(response.body()));
        }

        try (JsonReader reader = Json.createReader(new StringReader(response.body()))) {
            JsonValue value = Json.createPointer("/candidates/0/content/parts/0/inlineData/data")
                    .getValue(reader.readObject());

            if (value instanceof JsonString data && !data.getString().isBlank()) {
                return toWav(Base64.getDecoder().decode(data.getString()));
            }
            throw new IOException("Gemini n'a renvoyé aucun audio.");
        } catch (JsonException exception) {
            throw new IOException("La réponse Gemini ne contient pas d'audio lisible.", exception);
        }
    }

    // Ajoute l'en-tête WAV de 44 octets devant les données PCM brutes
    private static byte[] toWav(byte[] pcm) {
        ByteBuffer buffer = ByteBuffer.allocate(44 + pcm.length).order(ByteOrder.LITTLE_ENDIAN);
        buffer.put("RIFF".getBytes(StandardCharsets.US_ASCII));
        buffer.putInt(36 + pcm.length);
        buffer.put("WAVE".getBytes(StandardCharsets.US_ASCII));
        buffer.put("fmt ".getBytes(StandardCharsets.US_ASCII));
        buffer.putInt(16);
        buffer.putShort((short) 1);               // PCM
        buffer.putShort((short) 1);               // mono
        buffer.putInt(SAMPLE_RATE);
        buffer.putInt(SAMPLE_RATE * 2);           // octets par seconde
        buffer.putShort((short) 2);               // octets par échantillon
        buffer.putShort((short) 16);              // bits par échantillon
        buffer.put("data".getBytes(StandardCharsets.US_ASCII));
        buffer.putInt(pcm.length);
        buffer.put(pcm);
        return buffer.array();
    }

    private static String extractError(String body) {
        try (JsonReader reader = Json.createReader(new StringReader(body))) {
            JsonObject error = reader.readObject().getJsonObject("error");
            return error.getString("status", "?") + " - " + error.getString("message", "?");
        } catch (RuntimeException exception) {
            return body.length() > 300 ? body.substring(0, 300) : body;
        }
    }
}

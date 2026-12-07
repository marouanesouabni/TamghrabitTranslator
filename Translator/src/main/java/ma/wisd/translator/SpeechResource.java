package ma.wisd.translator;

import jakarta.json.Json;
import jakarta.json.JsonObject;
import jakarta.json.JsonString;
import jakarta.ws.rs.Consumes;
import jakarta.ws.rs.POST;
import jakarta.ws.rs.Path;
import jakarta.ws.rs.Produces;
import jakarta.ws.rs.core.MediaType;
import jakarta.ws.rs.core.Response;

import java.io.IOException;
import java.net.http.HttpTimeoutException;

@Path("/speak")
public class SpeechResource {

    private static final GeminiSpeechClient TTS = new GeminiSpeechClient();
    private static final LruCache<byte[]> CACHE = new LruCache<>(30);

    @POST
    @Consumes(MediaType.APPLICATION_JSON)
    @Produces({"audio/wav", MediaType.APPLICATION_JSON})
    public Response speak(JsonObject request) {
        if (request == null
                || !(request.get("text") instanceof JsonString text)
                || text.getString().isBlank()) {
            return error(400, "Le champ text doit contenir un texte non vide.");
        }

        String source = text.getString().strip();

        byte[] cached = CACHE.get(source);
        if (cached != null) {
            return Response.ok(cached, "audio/wav").build();
        }

        String apiKey = System.getenv("GEMINI_API_KEY");
        if (apiKey == null || apiKey.isBlank()) {
            return error(500, "La variable GEMINI_API_KEY manque côté serveur.");
        }

        try {
            byte[] audio = TTS.speak(source, apiKey.strip());
            CACHE.put(source, audio);
            return Response.ok(audio, "audio/wav").build();
        } catch (HttpTimeoutException exception) {
            return error(504, "Gemini a mis trop de temps à répondre.");
        } catch (IOException exception) {
            return error(502, exception.getMessage());
        } catch (InterruptedException exception) {
            Thread.currentThread().interrupt();
            return error(503, "La synthèse vocale a été interrompue.");
        }
    }

    private Response error(int status, String message) {
        JsonObject body = Json.createObjectBuilder().add("error", message).build();
        return Response.status(status).entity(body).type(MediaType.APPLICATION_JSON).build();
    }
}

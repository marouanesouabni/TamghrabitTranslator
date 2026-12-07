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

@Path("/translate")
@Consumes(MediaType.APPLICATION_JSON)
@Produces(MediaType.APPLICATION_JSON)
public class TranslatorResource {

    private static final GeminiClient GEMINI = new GeminiClient();
    private static final LruCache<String> CACHE = new LruCache<>(200);

    @POST
    public Response translate(JsonObject request) {
        if (request == null
                || !(request.get("text") instanceof JsonString text)
                || text.getString().isBlank()) {
            return error(400, "Le champ text doit contenir un texte non vide.");
        }

        String source = text.getString().strip();

        String cached = CACHE.get(source);
        if (cached != null) {
            return ok(cached);
        }

        String apiKey = System.getenv("GEMINI_API_KEY");
        if (apiKey == null || apiKey.isBlank()) {
            return error(500, "La variable GEMINI_API_KEY manque côté serveur.");
        }

        try {
            String translation = GEMINI.translate(source, apiKey.strip());
            CACHE.put(source, translation);
            return ok(translation);
        } catch (HttpTimeoutException exception) {
            return error(504, "Gemini a mis trop de temps à répondre.");
        } catch (IOException exception) {
            return error(502, exception.getMessage());
        } catch (InterruptedException exception) {
            Thread.currentThread().interrupt();
            return error(503, "La traduction a été interrompue.");
        }
    }

    private Response ok(String translation) {
        JsonObject result = Json.createObjectBuilder()
                .add("translation", translation)
                .build();
        return Response.ok(result).build();
    }

    private Response error(int status, String message) {
        JsonObject body = Json.createObjectBuilder()
                .add("error", message)
                .build();

        return Response.status(status).entity(body).build();
    }
}

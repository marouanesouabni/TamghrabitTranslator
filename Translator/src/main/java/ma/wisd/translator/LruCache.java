package ma.wisd.translator;

import java.util.LinkedHashMap;
import java.util.Map;

public class LruCache<V> {

    private final Map<String, V> map;

    public LruCache(int maxEntries) {
        this.map = new LinkedHashMap<>(16, 0.75f, true) {
            @Override
            protected boolean removeEldestEntry(Map.Entry<String, V> eldest) {
                return size() > maxEntries;
            }
        };
    }

    public synchronized V get(String key) {
        return map.get(key);
    }

    public synchronized void put(String key, V value) {
        map.put(key, value);
    }
}

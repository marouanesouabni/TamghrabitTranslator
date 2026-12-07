import React, { useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Button,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
} from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import * as SecureStore from 'expo-secure-store';
import { Buffer } from 'buffer';

const API_URL = process.env.EXPO_PUBLIC_TRANSLATOR_URL;
const WILDFLY_USER = 'translator';
const PASSWORD_KEY = 'tamghrabit.wildfly.password';

export default function App() {
  const [password, setPassword] = useState(null);
  const [draftPassword, setDraftPassword] = useState('');
  const [source, setSource] = useState('');
  const [translation, setTranslation] = useState('');
  const [error, setError] = useState('');
  const [ready, setReady] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    SecureStore.getItemAsync(PASSWORD_KEY)
      .then(setPassword)
      .catch(() => setError('Impossible de lire le mot de passe enregistré.'))
      .finally(() => setReady(true));
  }, []);

  async function savePassword() {
    if (!draftPassword) return;

    setBusy(true);
    setError('');
    try {
      await SecureStore.setItemAsync(PASSWORD_KEY, draftPassword);
      setPassword(draftPassword);
      setDraftPassword('');
    } catch {
      setError('Impossible d’enregistrer le mot de passe sur ce téléphone.');
    } finally {
      setBusy(false);
    }
  }

  async function translate() {
    const text = source.trim();
    if (!text || !password || busy) return;

    setError('');
    setTranslation('');
    if (!API_URL) {
      setError('Configure EXPO_PUBLIC_TRANSLATOR_URL dans .env.local.');
      return;
    }

    setBusy(true);
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 60000);

    try {
      const credentials = Buffer.from(`${WILDFLY_USER}:${password}`, 'utf8')
        .toString('base64');
      const response = await fetch(API_URL, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          Authorization: `Basic ${credentials}`,
        },
        body: JSON.stringify({ text }),
        signal: controller.signal,
      });

      if (response.status === 401) {
        await SecureStore.deleteItemAsync(PASSWORD_KEY).catch(() => {});
        setPassword(null);
        setError('Mot de passe refusé. Saisis le mot de passe du compte translator.');
        return;
      }

      if (!response.ok) {
        setError(`Le service de traduction a répondu HTTP ${response.status}.`);
        return;
      }

      const data = await response.json().catch(() => null);
      if (typeof data?.translation !== 'string' || !data.translation.trim()) {
        setError('Le serveur n’a renvoyé aucune traduction.');
        return;
      }

      setTranslation(data.translation);
    } catch {
      setError(controller.signal.aborted
        ? 'Le serveur a mis trop de temps à répondre.'
        : 'Impossible de joindre WildFly. Vérifie l’adresse de l’API et le Wi-Fi.');
    } finally {
      clearTimeout(timeout);
      setBusy(false);
    }
  }

  return (
    <SafeAreaProvider>
      <SafeAreaView style={styles.screen}>
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          <Text style={styles.title}>Tamghrabit Translator</Text>

          {!ready ? (
            <ActivityIndicator />
          ) : password === null ? (
            <>
              <Text>Mot de passe WildFly du compte {WILDFLY_USER}</Text>
              <TextInput
                style={styles.input}
                value={draftPassword}
                onChangeText={setDraftPassword}
                accessibilityLabel="Mot de passe WildFly"
                secureTextEntry
              />
              <Button title="Enregistrer" onPress={savePassword} disabled={busy || !draftPassword} />
            </>
          ) : (
            <>
              <Text>Texte à traduire</Text>
              <TextInput
                style={[styles.input, styles.source]}
                value={source}
                onChangeText={setSource}
                accessibilityLabel="Texte à traduire"
                multiline
              />
              <Button title={busy ? 'Traduction en cours…' : 'Traduire'}
                onPress={translate} disabled={busy || !source.trim()} />
            </>
          )}

          {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}

          {translation ? (
            <>
              <Text>Traduction en darija</Text>
              <Text selectable style={styles.darija}>{translation}</Text>
            </>
          ) : null}
        </ScrollView>
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: '#f5f8f7' },
  content: { padding: 20, gap: 12 },
  title: { fontSize: 25, fontWeight: '700', color: '#132c28' },
  input: {
    backgroundColor: '#fff',
    borderWidth: 1,
    borderColor: '#96aba5',
    borderRadius: 8,
    padding: 12,
    fontSize: 16,
  },
  source: { minHeight: 112, textAlignVertical: 'top' },
  error: { color: '#9a2c24' },
  darija: { fontSize: 20, textAlign: 'right', writingDirection: 'rtl' },
});
#!/usr/bin/env python3
"""Client Python du service Tamghrabit Translator (anglais, français... vers darija)."""

import argparse
import getpass
import os
import sys

import requests

DEFAULT_URL = "http://127.0.0.1:8081/Translator-1.0-SNAPSHOT/api/translate"


def translate(text, url, user, password, timeout=45):
    """Envoie le texte à l'API et renvoie la traduction en darija."""
    try:
        response = requests.post(
            url,
            json={"text": text},
            auth=(user, password),  # HTTP Basic Auth
            timeout=timeout,
        )
    except requests.ConnectionError:
        raise RuntimeError("Serveur injoignable. WildFly est-il démarré ?")
    except requests.Timeout:
        raise RuntimeError("Le serveur met trop de temps à répondre.")

    if response.status_code == 401:
        raise RuntimeError("Identifiants incorrects.")

    try:
        data = response.json()
    except ValueError:
        data = {}

    if not response.ok:
        raise RuntimeError(data.get("error", f"Erreur HTTP {response.status_code}"))

    return data["translation"]


def get_credentials(args):
    user = args.user or os.environ.get("TRANSLATOR_USER") or input("Utilisateur : ")
    password = os.environ.get("TRANSLATOR_PASSWORD") or getpass.getpass("Mot de passe : ")
    return user, password


def interactive(url, user, password):
    print("Tamghrabit - tape un texte et valide avec Entrée (ligne vide pour quitter).")
    while True:
        try:
            text = input("> ").strip()
        except EOFError:
            break
        if not text:
            break
        try:
            print(translate(text, url, user, password))
        except RuntimeError as error:
            print(f"Erreur : {error}", file=sys.stderr)


def main():
    parser = argparse.ArgumentParser(description="Traduit un texte vers la darija marocaine.")
    parser.add_argument("text", nargs="*", help="texte à traduire (sinon : stdin ou mode interactif)")
    parser.add_argument("--url", default=os.environ.get("TRANSLATOR_URL", DEFAULT_URL),
                        help="URL de l'API (défaut : service local)")
    parser.add_argument("--user", help="nom d'utilisateur (sinon TRANSLATOR_USER)")
    args = parser.parse_args()

    user, password = get_credentials(args)

    if args.text:
        text = " ".join(args.text)
    elif not sys.stdin.isatty():
        text = sys.stdin.read().strip()
    else:
        interactive(args.url, user, password)
        return

    try:
        print(translate(text, args.url, user, password))
    except RuntimeError as error:
        print(f"Erreur : {error}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()

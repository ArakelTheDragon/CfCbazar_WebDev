#!/usr/bin/env python3
"""Generate Q/A via Ollama, map words→IDs, train variable-length neural API."""

import json
import random
import re
import time
import requests

OLLAMA_URL = "https://ollama.com/api/chat"
OLLAMA_KEY = "0e1716d71f42480399584146a6a86285._1eZmJVmIbWVyCOjyRgRFh_T"
MODEL      = "gemma4:31b"
NEURAL_URL = "https://cfcbazar.8bit.ca/diy/neural_v4/api.php"
DATA_PATH  = "data.json"
MAX_SEQ    = 32

with open(DATA_PATH) as f:
    num2word = {int(k): v for k, v in json.load(f).items()}
word2num = {v.lower(): k for k, v in num2word.items()}

TOPICS = [
    "weather", "food", "travel", "work", "health", "family",
    "sports", "money", "school", "pets", "music", "time",
    "shopping", "friends", "home", "city", "nature", "books",
]

def ollama(prompt: str) -> str:
    r = requests.post(
        OLLAMA_URL,
        headers={
            "Content-Type": "application/json",
            "Authorization": f"Bearer {OLLAMA_KEY}",
        },
        json={
            "model": MODEL,
            "messages": [{"role": "user", "content": prompt}],
            "stream": False,
        },
        timeout=120,
    )
    r.raise_for_status()
    return r.json()["message"]["content"].strip()

def words_to_ints(text: str) -> list[int]:
    tokens = re.findall(r"[a-zA-Z']+", text.lower())
    ints = [word2num[t] for t in tokens if t in word2num]
    if not ints:
        ints = [0]
    return ints[:MAX_SEQ]

def make_pair() -> dict:
    topic = random.choice(TOPICS)
    raw = ollama(
        f"Invent a new short everyday question about {topic} "
        f"and a one-sentence answer. Do not reuse previous answers. "
        f"Reply exactly:\nQ: <question>\nA: <answer>"
    )
    qm = re.search(r"Q:\s*(.+)", raw, re.I)
    am = re.search(r"A:\s*(.+)", raw, re.I)
    q = qm.group(1).strip() if qm else raw.split("\n")[0]
    a = am.group(1).strip() if am else raw.split("\n")[-1]

    inp = words_to_ints(q)
    out = words_to_ints(a)
    print(f"Q: {q}\nA: {a}")
    print(f"in ({len(inp)}): {inp}\nout({len(out)}): {out}\n")
    return {"input": inp, "output": out}

def learn(pairs: list[dict], epochs: int = 1) -> dict:
    r = requests.post(
        f"{NEURAL_URL}?action=learn",
        headers={"Content-Type": "application/json"},
        json={"pairs": pairs, "epochs": epochs},
        timeout=180,
    )
    print("RAW:", r.status_code, r.text[:400])
    r.raise_for_status()
    if not r.text.strip():
        raise RuntimeError("empty response from learn API")
    return r.json()

def main(n: int = 1000, epochs: int = 1, batch: int = 5):
    pairs = []
    for i in range(n):
        print(f"--- pair {i+1}/{n}")
        try:
            pairs.append(make_pair())
        except Exception as e:
            print("fail:", e)
            time.sleep(5)
            continue

        if len(pairs) >= batch:
            print("training batch …")
            try:
                print(json.dumps(learn(pairs, epochs), indent=2))
            except Exception as e:
                print("learn fail:", e)
            pairs = []
            time.sleep(2)

    if pairs:
        print("final training …")
        try:
            print(json.dumps(learn(pairs, epochs), indent=2))
        except Exception as e:
            print("learn fail:", e)

if __name__ == "__main__":
    main()

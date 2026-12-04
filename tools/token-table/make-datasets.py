"""Writes the synthetic datasets for the token table. Deterministic (fixed seed);
the output is committed, rerun only to change the data on purpose."""
import json
import random

rng = random.Random(20261204)
FIRST = ['Анна', 'Олег', 'Иван', 'Мария', 'Сергей', 'Ольга', 'Павел', 'Нина', 'Денис', 'Алёна']
LAST = ['Смирнов', 'Кузнецов', 'Попов', 'Васильев', 'Петров', 'Соколов', 'Новиков', 'Морозов']
WORDS = ('матч команда защита атака гол пас удар вратарь фланг тренер сезон таблица '
         'очки победа ничья поражение стадион трибуна болельщик форма').split()
EN = 'match team defence attack goal pass shot keeper wing coach season table'.split()


def sentence(n, words=WORDS):
    text = ' '.join(rng.choice(words) for _ in range(n))
    return text[0].upper() + text[1:] + rng.choice(['.', '!', '?', '...'])


def nick():
    return rng.choice(['fan', 'red', 'blue', 'army', 'north']) + str(rng.randint(1, 999))


def stamp(i):
    return f'2026-11-{1 + i % 28:02d} {10 + i % 12:02d}:{i * 7 % 60:02d}'


datasets = {
    'short_table': [
        {'id': str(i), 'name': f'{rng.choice(FIRST)} {rng.choice(LAST)}', 'role': rng.choice(['admin', 'editor', 'viewer'])}
        for i in range(1, 6)
    ],
    'messages': [
        {'id': str(1000 + i), 'author': nick(), 'posted': stamp(i), 'text': sentence(rng.randint(6, 30))}
        for i in range(200)
    ],
    'player_stats': [
        {'number': i, 'games': rng.randint(0, 30), 'minutes': rng.randint(0, 2700), 'goals': rng.randint(0, 15),
         'assists': rng.randint(0, 10), 'yellow': rng.randint(0, 8), 'rating': round(rng.uniform(5.5, 8.5), 2)}
        for i in range(1, 49)
    ],
    'tool_feed': [
        {
            'id': 5000 + i,
            'author': {'id': rng.randint(1, 300), 'name': nick(), 'rank': rng.choice(['new', 'regular', 'veteran'])},
            'posted': stamp(i),
            'reply_to': None if rng.random() < 0.4 else {'id': 4990 + i, 'author': nick()},
            'text': sentence(rng.randint(5, 25)),
            'likes': rng.randint(0, 40),
        }
        for i in range(20)
    ],
    'articles': [
        {
            'title': sentence(rng.randint(4, 8)),
            'lead': sentence(rng.randint(12, 20)),
            'body': '\n\n'.join(sentence(rng.randint(15, 40)) for _ in range(rng.randint(2, 4))),
            'tags': rng.sample(WORDS, 3),
            'url': f'https://example.org/news/{2026}/{i}',
        }
        for i in range(10)
    ],
    'match_report': {
        'home': 'Home FC', 'away': 'Away United', 'score': '2:1', 'attendance': 18342,
        'events': [
            {'minute': m, 'team': rng.choice(['home', 'away']), 'type': rng.choice(['goal', 'yellow', 'sub', 'shot']),
             'player': rng.randint(1, 48)}
            for m in sorted(rng.sample(range(1, 95), 30))
        ],
        'lineups': [
            {'team': t, 'number': n, 'position': rng.choice(['GK', 'DF', 'MF', 'FW']), 'minutes': rng.choice([90, 90, 90, 63, 27])}
            for t in ['home', 'away'] for n in rng.sample(range(1, 49), 11)
        ],
    },
    'english_messages': [
        {'id': str(i), 'author': nick(), 'text': sentence(rng.randint(6, 20), EN)}
        for i in range(100)
    ],
}

for name, data in datasets.items():
    with open(f'datasets/{name}.json', 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, indent=1)
        f.write('\n')
print('wrote', len(datasets), 'datasets')

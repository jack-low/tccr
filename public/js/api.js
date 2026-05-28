export async function api(payload) {
    const res = await fetch('/api.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(payload)
    });

    const text = await res.text();
    let data;

    try {
        data = JSON.parse(text);
    } catch (e) {
        throw new Error(`API応答をJSONとして解析できません。HTTP ${res.status}: ${text.slice(0, 300)}`);
    }

    if (!res.ok || !data.ok) {
        throw new Error(data.error || `API error: HTTP ${res.status}`);
    }

    return data;
}

export async function loadConfig(sessionToken = '') {
    const res = await fetch('/api.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            action: 'training_config',
            session_token: sessionToken
        }),
        cache: 'no-store'
    });

    if (!res.ok) {
        throw new Error(`研修設定を読み込めません: HTTP ${res.status}`);
    }

    const data = await res.json();

    if (!data.ok) {
        throw new Error(data.error || '研修設定を読み込めません');
    }

    return {
        ...data.config,
        training_id: data.training_id,
        training_version_id: data.training_version_id,
        version_number: data.version_number,
        version_name: data.version_name
    };
}

const sendBtn = document.getElementById('sendBtn');
const result = document.getElementById('result');

sendBtn.addEventListener('click', async () => {
    const payload = {
        action: 'echo',
        staff_id: 'A001',
        name: '山田 太郎',
        score: 80,
        updated_at: new Date().toISOString()
    };

    try {
        const res = await fetch('/api.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });

        const text = await res.text();
        result.textContent = `HTTP Status: ${res.status}\n\n${text}`;
    } catch (e) {
        result.textContent = '通信エラー:\n' + e.message;
    }
});

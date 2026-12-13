<?php
declare(strict_types=1);

/** Configurações guardadas no banco (tabela settings). */
function setting_get(string $key, ?string $default = null): ?string
{
    $s = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $s->execute([$key]);
    $v = $s->fetchColumn();
    return $v === false ? $default : $v;
}

function setting_set(string $key, string $value): void
{
    db()->prepare('REPLACE INTO settings (k, v, updated_at) VALUES (?, ?, ?)')->execute([$key, $value, now()]);
}

/** Textos padrão da página inicial. O gestor altera em Painel → Site. */
function site_defaults(): array
{
    $g = config()['gym'];
    return [
        'gym' => [
            'address' => $g['address'] ?? '', 'phone' => $g['phone'] ?? '', 'whatsapp' => $g['whatsapp'] ?? '',
            'email' => $g['email'] ?? '', 'hours' => $g['hours'] ?? '', 'instagram' => '',
        ],
        'hero' => [
            'eyebrow' => 'Academia · Musculação · Funcional',
            'title' => 'Treine onde a disciplina', 'title_hl' => 'encontra a força.',
            'lead' => 'Na Brother Fitness você treina com equipamentos de alto nível, espaço amplo de musculação e acompanhamento de perto, e entra com o seu rosto, a qualquer hora do dia.',
            'btn1' => 'Ver planos', 'btn2' => 'Agende uma visita',
            'stat1_v' => '24h', 'stat1_l' => 'Acesso liberado',
            'stat2_v' => '100%', 'stat2_l' => 'Entrada por reconhecimento facial',
            'stat3_v' => 'Online', 'stat3_l' => 'Mensalidade e acessos na área do aluno',
            'chip1_t' => 'Acesso facial', 'chip1_s' => 'Sem cartão, sem fila',
            'chip2_t' => 'Aberto 24h', 'chip2_s' => 'No horário do seu plano',
        ],
        'ticker' => ['show' => '1', 'words' => 'Força, Disciplina, Musculação, Funcional, Resultado, Irmandade, Constância, Evolução'],
        'about' => [
            'kicker' => 'A academia', 'title' => 'Mais do que um lugar para treinar',
            'text' => 'Estrutura pensada para quem leva o treino a sério, do primeiro dia até o próximo recorde.',
            'f1_t' => 'Estrutura completa', 'f1_p' => 'Musculação e área funcional com equipamentos revisados com frequência, para o treino render mais e com segurança.',
            'f2_t' => 'Entrada pelo rosto', 'f2_p' => 'Catraca com reconhecimento facial: chegou, olhou, entrou. Sem cartão para esquecer em casa.',
            'f3_t' => 'Treine no seu horário', 'f3_p' => 'Acesso 24 horas, dentro do horário que o seu plano permite. A academia se encaixa na sua rotina.',
            'f4_t' => 'Tudo na palma da mão', 'f4_p' => 'Acompanhe mensalidade, pagamentos e histórico de acessos direto pela área do aluno.',
        ],
        'steps' => [
            'show' => '1', 'kicker' => 'Como começar', 'title' => 'Do primeiro contato ao primeiro treino em três passos',
            'text' => 'Sem burocracia. Você escolhe o plano, faz o cadastro na recepção e já sai treinando.', 'btn' => 'Quero começar',
            's1_t' => 'Escolha o plano', 's1_p' => 'Veja as opções abaixo e escolha a que combina com o seu ritmo.',
            's2_t' => 'Cadastre o rosto', 's2_p' => 'Na recepção registramos sua foto para liberar a catraca facial.',
            's3_t' => 'Bora treinar', 's3_p' => 'Acesso liberado. Acompanhe tudo pela área do aluno.',
        ],
        'plans' => [
            'kicker' => 'Planos', 'title' => 'Escolha o seu ritmo',
            'text' => 'Todos os planos incluem acesso facial, musculação, área funcional e a área do aluno.',
            'features' => "Acesso pela catraca com reconhecimento facial\nMusculação e treino funcional\nÁrea do aluno com pagamentos e acessos",
            'btn' => 'Assinar plano',
        ],
        'hours' => ['note' => 'Com o acesso facial, você entra dentro do horário que o seu plano permite.'],
        'cta' => [
            'show' => '1', 'title' => 'Seu próximo treino começa', 'title_hl' => 'hoje.',
            'text' => 'Venha conhecer a estrutura da Brother Fitness e treine com quem leva a sério.',
            'btn1' => 'Escolher meu plano', 'btn2' => 'Já sou aluno',
        ],
        'footer' => ['text' => 'Musculação, treino funcional e acompanhamento de perto. Acesso 24h por reconhecimento facial.'],
    ];
}

/** Conteúdo do site: padrão + o que o gestor salvou. */
function site_content(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $c = site_defaults();
    try {
        $saved = json_decode((string)setting_get('site_content', '{}'), true) ?: [];
    } catch (Throwable $e) {
        $saved = [];
    }
    foreach ($saved as $sec => $vals) {
        if (!isset($c[$sec]) || !is_array($vals)) continue;
        foreach ($vals as $k => $v) {
            if (array_key_exists($k, $c[$sec]) && is_string($v)) $c[$sec][$k] = $v;
        }
    }
    return $c;
}

function gym(): array
{
    return site_content()['gym'];
}

/** Extrai o ID de um link do YouTube (watch, youtu.be, shorts, embed) ou aceita o ID puro. */
function youtube_id(string $url): ?string
{
    $url = trim($url);
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) return $url;
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) return $m[1];
    return null;
}

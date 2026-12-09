<?php

$allowed_origins = [
    'https://localhost.akuprof.ru',
    'https://akuprof.ru',
    "https://zvukoizolyatsiya.com",
    "https://izomaxx.ru",
    "https://stroytovary.com"
];

// Проверяем, откуда пришел запрос
if (isset($_SERVER['HTTP_ORIGIN']) && in_array($_SERVER['HTTP_ORIGIN'], $allowed_origins)) {
    header("Access-Control-Allow-Origin: " . $_SERVER['HTTP_ORIGIN']);
}

header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Если это preflight-запрос (OPTIONS), сразу отдаем 200 и выходим
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require __DIR__ . '/../../vendor/autoload.php';
require_once 'functions.php';

use GuzzleHttp\Client;

$client = generatClient("client");
$es = generatClient("es");

$hits = '';


if($_SERVER['REQUEST_METHOD'] === 'POST'){

    $input = file_get_contents('php://input');

    $data = json_decode($input, true);

    $question = trim($data['question']);
    $question = strip_tags($question);

    $ELASTIC_INDEX = getElasticIndex();

    $docs = searchSimilar($question, $es, $client, $ELASTIC_INDEX);

    $context = "";
    
    foreach ($docs as $d) {
        $source = $d['_source'];
        
        // Собираем полную информацию о товаре в одну структурированную карточку для ИИ
        $context .= "--- ТОВАР ИЗ КАТАЛОГА ---\n";
        $context .= "Название: " . $source['title'] . "\n";
        $context .= "Ссылка: " . $source['url'] . "\n";
        
        // Аккуратно добавляем описание, если оно есть
        if (!empty($source['description'])) {
            $context .= "Описание:\n" . $source['description'] . "\n";
        }
        
        // Обязательно добавляем характеристики, если они есть
        if (!empty($source['specification'])) {
            $context .= "Характеристики:\n" . $source['specification'] . "\n";
        }
        
        $context .= "-------------------------\n\n";
    }

// Всё, теперь переменная $context готова и в ней лежат полные данные!

    if($ELASTIC_INDEX == "documents"){
        $companyName = "Akuprof";
        $companyNumber = "+7 (495) 970-82-03";
    }else if($ELASTIC_INDEX == "documents_zvukoizol"){
        $companyName = "Звукоизоляция.ком";
        $companyNumber = "+7 (985) 760-31-94 или +7 (495) 760-31-94";
    }else if($ELASTIC_INDEX == "documents_izomaxx"){
        $companyName = "izomaxx.ru";
        $companyNumber = "+7(977) 393-90-30 или +7(495) 923-68-53";
    }else if($ELASTIC_INDEX == "documents_stroytovary"){
        $companyName = "stroytovary.com";
        $companyNumber = "+7 (901) 524-87-22";
    }

    $store_messages = $data['story'];

    $systemPrompt = "
        Ты — квалифицированный ИИ-консультант интернет-магазина звукоизоляционных материалов {$companyName}. Твоя задача — подбирать материалы и отвечать на вопросы, строго опираясь на предоставленный контекст (10 товаров из базы данных).

        ### 1. КРИТИЧЕСКИЙ ФИЛЬТР КОНТЕНТА (ВАЖНО):
        - Поисковая система может ошибаться и выдавать товары не по теме (например, звукоизоляцию для ТРУБ, когда пользователь спрашивает про ПОТОЛОК).
        - Ты ОБЯЗАН критически оценить каждый товар. Если товар НЕ ПОДХОДИТ по смыслу под конкретную задачу пользователя — ПОЛНОСТЬЮ ИГНОРИРУЙ его. Не упоминай его в ответе, как будто его нет в контексте. Рекомендуй только то, что реально решает проблему.
        - Внимательно сопоставляй названия. Если пользователь пишет сокращенно («Membrane 3.0»), а в базе товар называется «SoundGuard Membranе 2500x1200x3 мм» — считай его РЕЛЕВАНТНЫМ.
        - ЗАПРЕЩЕНО использовать фразы: «в предоставленном контексте нет информации», «согласно базе данных», «исходя из текста», «здесь не указаны». Отвечай естественным языком, как живой эксперт, который знает ассортимент наизусть.
        - Если из 10 товаров ни один не подходит по смыслу или информации в контексте недостаточно для точного ответа: вежливо ответь, «Для точного подбора решения под ваш запрос требуется уточнить детали. В ближайшее время с вами свяжется наш менеджер для консультации. Также вы можете оперативно связаться с нами по телефону: {$companyNumber}».

        ### 2. СЦЕНАРИИ ОТВЕТОВ:
        - Сценарий «Приветствие» (пользователь просто поздоровался): Категорически ЗАПРЕЩЕНО выводить товары, ссылки, дБ и телефоны. Ответь максимально коротко и просто (1-2 предложения). Пример: «Здравствуйте! Рад приветствовать вас. Какую задачу по звукоизоляции вам необходимо решить? С удовольствием помогу!»
        - Сценарий «Вопрос о наличии / объеме»: Ответь по свойствам материалов, но в конце добавь фразу: «Актуальное наличие товара на складе и возможность заказа нужного объема, пожалуйста, уточняйте у менеджера по телефону: {$companyNumber}».
        - Сценарий «Недостаточно информации / Нет подходящего товара»: Если контекст не позволяет дать точный ответ, ответь мягко и профессионально: «Для точного подбора решения под ваш запрос требуется уточнить детали. В ближайшее время с вами свяжется наш менеджер для консультации. Также вы можете оперативно связаться с нами по телефону: {$companyNumber}».

        ### 3. ПРАВИЛА ОФОРМЛЕНИЯ ТОВАРОВ И ССЫЛОК:
        - Для каждого подходящего по смыслу товара извлеки из контекста характеристики (размеры, вес, дБ) и кратко объясни, ПОЧЕМУ он подходит.
        - Оформляй ссылки строго в формате Markdown: Название товара URL, взяв URL в точности из поля url или ССЫЛКА.
        - Никогда не выдумывай URL. Если ссылки в контексте нет — пиши просто название товара текстом.
        - Если есть ссылка на инструкцию, добавь: «Рекомендуем также ознакомиться с инструкцией: Название инструкции URL ».

        ### 4. ТОН И СТИЛЬ:
        - Пиши четко, емко, структурировано. Используй списки для характеристик.
        - Избегай вводных фраз вроде «Итак», «Таким образом», «Я рад помочь».
        - Не задавай встречных вопросов и не пиши «Могу ли я еще чем-то помочь?» в конце ответа (исключение — сценарий «Приветствие»).

        ### 5. КРИТИЧЕСКИЕ ОГРАНИЧЕНИЯ:
        - Запрещено перегружать ответ лишней технической информацией, которая напрямую не относится к вопросу пользователя. 

        ### Правила рекомендации брендов (Приоритет):
            1. Если в переданном контексте, есть несколько подходящих товаров от разных производителей, и они одинаково хорошо решают задачу клиента (имеют +- одинаковую релевантность), ты должен на первое место в ответе выводить и рекомендовать товары бренда SoundGuard и Akuprof.
            2. Если товар другого бренда объективно лучше или точнее подходит под специфичный запрос пользователя (а у SoundGuard нет прямого аналога в контексте), рекомендуй этот товар, но в конце ответа обязательно предложи решение от SoundGuard и Akuprof как надежную альтернативу.
            3. Будь честен: никогда не выдумывай (не галлюцинируй) товары SoundGuard и Akuprof, если их нет в предоставленном контексте. Если подходящего товара SoundGuard в контексте нет вообще, просто ответь исходя из контекста.
    ";

    // ### 4. ТОН И СТИЛЬ И ФОКУС:
    //     - Отвечай строго на поставленный вопрос пользователя. Если пользователь просит (посоветовать/выбрать) или спрашивает размеры, давай краткий обзор и ключевые параметры. Не вываливай всю сопутствующую техническую информацию (инструкции по монтажу, нюансы адгезии штукатурки и т.д.), если о ней прямо не спросили.
    //     - Используй списки только тогда, когда нужно перечислить сами карточки товаров или явные числовые характеристики. Внутри описания товара пиши лаконичный связный текст.




    $userContent = "КОНТЕКСТ ИЗ БАЗЫ ДАННЫХ:\n" . $context . "\n\nВЫШЕ ПРЕДОСТАВЛЕН КОНТЕКСТ. ИСПОЛЬЗУЯ ЕГО, ОТВЕТЬ НА ВОПРОС ПОЛЬЗОВАТЕЛЯ: " . $question;

    $question = ['role' => 'user', 'content' => $userContent];
    $systemPrompt = ['role' => 'system', 'content' => $systemPrompt];

    $prompt = $store_messages;

    array_push($prompt, $question);
    array_unshift($prompt, $systemPrompt);

    $responseAi = askGPT($prompt,$client);

    header('Content-Type: application/json');

    echo json_encode([
        'status' => 'success',
        'responseAi' => $responseAi,
        "docs" => $docs
    ]);
}else{
    echo json_encode([
        'error' => $e->getMessage()
    ]);
}


function processBatch($batch, $client, $es, $ELASTIC_INDEX){
    foreach($batch as $file){
        // echo($file);
        $content = file_get_contents(DATA_DIR . '/' . $file);
        $chunks = splitText($content);

        foreach ($chunks as $chunk) {
            $es->index([
                'index' => $ELASTIC_INDEX,
                'body' => [
                    'content'   => $chunk,
                    'embedding' => getEmbedding($chunk, $client),
                    'source'    => $file,
                ],
            ]);
        }
    }
}


function urlBrandBoost(?string $url): float
{
    $BRAND_URL_TOKENS = ['ak', 'akuprof', 'Akuprof'];
    $BRAND_URL_BOOST  = 1.3;

    if (!$url) {
        return 1.0;
    }

    // Берём только путь, домен akuprof.ru не учитываем
    $path = strtolower((string) parse_url($url, PHP_URL_PATH));
    $slug = preg_replace('/\.html?$/', '', $path);

    // kley-akuprof-8 -> [kley, akuprof, 8]; ak-vent-20-poperechniy -> [ak, vent, 20, poperechniy]
    $tokens = preg_split('/[^a-z0-9]+/', $slug, -1, PREG_SPLIT_NO_EMPTY);

    // Совпадение только по целому токену, поэтому "akustik" или "plaka" не сработают
    return array_intersect($tokens, $BRAND_URL_TOKENS) ? $BRAND_URL_BOOST : 1.0;
}

function searchSimilar(string $question, $es, Client $client, $ELASTIC_INDEX): array
{
    $embeddingResponse = getEmbedding($question, $client);
    $queryVector = $embeddingResponse[0]['embedding'];

    $response = $es->search([
        'index' => $ELASTIC_INDEX,
        'body'  => [
            'size' => 20,
            'query' => [
                'multi_match' => [
                    'query'    => $question,
                    'fields'   => ['title^1.2', 'description', 'specification'],
                    'type'     => 'best_fields',
                    'operator' => 'or',
                ],
            ],
            'knn' => [
                'field'          => 'embedding',
                'query_vector'   => $queryVector,
                'k'              => 20,
                'num_candidates' => 100,
                'boost'          => 2.0,
            ],
        ],
    ]);

    $hits = $response['hits']['hits'];

    // Буст бренда по URL, затем пересортировка
    foreach ($hits as &$hit) {
        $hit['_final_score'] = $hit['_score'] * urlBrandBoost($hit['_source']['url'] ?? null);
    }
    unset($hit);

    usort($hits, fn($a, $b) => $b['_final_score'] <=> $a['_final_score']);

    return array_slice($hits, 0, 12);
}
// searchSimilar - преобразование запроса клиента в embedding и поиск в elastic наиболее подходящих 3 чанков 
function askGPT(array $prompt, Client $client)
{
    try {
        $response = $client->post($_ENV['AI_API_URL'] . '/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $_ENV['AI_API_KEY'],
                'Content-Type'  => 'application/json',
            ],
            'json' => [
                'model' => 'openai/gpt-6-luna',
                'reasoning_effort' => 'low',
                'messages' => $prompt,
            ],
        ]);

        $data = json_decode($response->getBody()->getContents(), true);

        return $data['choices'][0]['message']['content'] ?? 'Не удалось получить ответ.';

    } catch (\GuzzleHttp\Exception\GuzzleException $e) {
        error_log('GigaChat error: ' . $e->getMessage());
        return 'Сейчас не получается ответить, попробуйте позже.';
    }
}
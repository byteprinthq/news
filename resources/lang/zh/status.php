<?php

return [
    'title' => ':name 状态',
    'all' => [
        'good' => '一切正常',
        'trouble' => '出现故障',
        'work' => '计划维护进行中',
        'unknown' => '近期没有检测数据',
    ],
    'measured' => '更新于',
    'section' => [
        'troubles' => '故障',
        'past' => '已解决',
        'work' => '计划维护',
        'news' => '动态',
        'nodes' => '最近 90 天',
    ],
    'kind' => [
        'info' => '信息',
        'work' => '计划维护',
        'trouble' => '故障',
        'good' => '好消息',
    ],
    'open' => '尚未解决',
    'planned' => '已计划',
    'running' => '进行中',
    'step' => [
        'looking' => '正在调查',
        'found' => '已找到原因',
        'watching' => '已修复，正在观察',
        'solved' => '已解决',
    ],
    'node' => [
        'good' => '正常',
        'away' => '无响应',
        'trouble' => '故障',
        'work' => '计划维护',
        'unknown' => '无数据',
    ],
    'days' => '最近 90 天响应率：:percent',
    'percent' => ':number%',
    'no_data' => '无数据',
    'ago' => '90 天前',
    'today' => '今天',
    'legend' => [
        'good' => '有响应',
        'bad' => '无响应',
        'work' => '计划维护',
        'none' => '无数据',
    ],
    'until' => '至',
    'about' => '涉及：',
    'more' => '了解更多',
    'feed' => 'Atom 订阅',
    'language' => '语言',
    'panel' => '前往面板',
    'empty' => '没有需要报告的内容。',
    'box' => [
        'open' => '状态页',
        'more' => '更多：:count',
    ],
    'guest' => [
        'head' => '通过邮件接收',
        'email' => '你的邮箱地址',
        'ask' => '给我发邮件',
        'about' => '你会先收到一个链接，确认后才会收到邮件。每封邮件都有退订链接。',
        'back' => '返回状态页',
        'sent' => [
            'title' => '请查看你的邮箱',
            'text' => '如果此地址可以接收我们的邮件，链接已在路上。请在 48 小时内打开。没有收到？请查看垃圾邮件，或一小时后再试。',
        ],
        'wrong' => [
            'title' => '这不是邮箱地址',
            'text' => '请返回再检查一下。',
        ],
        'busy' => [
            'title' => '请求过多',
            'text' => '请一小时后再试。',
        ],
        'confirm' => [
            'title' => '要接收这些邮件吗？',
            'text' => '之后你会收到 :name 的通知：故障、计划维护以及状态页上的其他消息。',
            'button' => '是的，请发送',
        ],
        'confirmed' => [
            'title' => '你现在会收到邮件',
            'text' => '从下一条通知开始。每封邮件末尾的链接可以退订。',
        ],
        'end' => [
            'title' => '不再接收邮件？',
            'text' => '你的地址将从这里删除。',
            'button' => '停止邮件',
        ],
        'ended' => [
            'title' => '已停止',
            'text' => '你不会再收到邮件，地址已删除。',
        ],
        'gone' => [
            'title' => '此链接已失效',
            'text' => '链接已超过 48 小时，或该地址已不在列表中，不会再向其发送邮件。',
        ],
    ],
];

<?php
declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\InvestmentModel;

/** Tool MCP untuk portofolio kripto & saham. */
final class InvestmentTools
{
    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function listInvestments(int $userId, array $args, array $config): array
    {
        $model = new InvestmentModel();
        return ['assets' => $model->listAssetsByUser($userId), 'trades' => $model->listTradesByUser($userId)];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function recordInvestmentTrade(int $userId, array $args, array $config): array
    {
        $args['source'] = 'ai_text';
        $result = (new InvestmentModel())->recordTrade($userId, $args, $config);
        return [
            'asset_id' => $result['asset_id'] ?? null,
            'trade_id' => $result['trade_id'] ?? null,
            'message' => 'Transaksi investasi dicatat.',
        ];
    }
}

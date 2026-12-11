<?php

declare(strict_types=1);

namespace app\merchant\service\finance;

use app\exception\BusinessException;
use Webman\Http\UploadFile;

final class FinanceVoucherStorage
{
    /** 应付付款凭证的存储子目录。 */
    private const string PAYABLE_DIRECTORY = 'payable-vouchers';
    /** 应收款凭证的存储子目录。 */
    private const string RECEIVABLE_DIRECTORY = 'receivable-vouchers';
    /** 允许上传的文件扩展名。 */
    private const array ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public function storePayable(UploadFile $file): string
    {
        return $this->store($file, self::PAYABLE_DIRECTORY, 'payment');
    }

    public function storeReceivable(UploadFile $file): string
    {
        return $this->store($file, self::RECEIVABLE_DIRECTORY, 'receipt');
    }

    public function deleteManagedFiles(iterable $paths): void
    {
        foreach ($paths as $path) {
            $this->deleteManagedFile((string)$path);
        }
    }

    private function store(UploadFile $file, string $directory, string $prefix): string
    {
        $extension = strtolower((string)$file->getUploadExtension());
        if (!$file->isValid() || !in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new BusinessException('凭证图片仅支持 jpg/jpeg/png/gif/webp');
        }

        $targetDirectory = base_path() . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
            . 'upload' . DIRECTORY_SEPARATOR . $directory;
        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0777, true) && !is_dir($targetDirectory)) {
            throw new BusinessException('创建凭证图片目录失败');
        }

        $filename = $prefix . '_' . bin2hex(random_bytes(12)) . '.' . $extension;
        if (!$file->move($targetDirectory . DIRECTORY_SEPARATOR . $filename)) {
            throw new BusinessException('保存凭证图片失败');
        }

        return '/upload/' . $directory . '/' . $filename;
    }

    private function deleteManagedFile(string $path): void
    {
        $normalizedPath = '/' . ltrim(str_replace('\\', '/', trim($path)), '/');
        if (!$this->isManagedPath($normalizedPath)) {
            return;
        }

        $fullPath = base_path() . DIRECTORY_SEPARATOR . 'public'
            . str_replace('/', DIRECTORY_SEPARATOR, $normalizedPath);
        if (is_file($fullPath)) {
            unlink($fullPath);
        }
    }

    private function isManagedPath(string $path): bool
    {
        foreach ([self::PAYABLE_DIRECTORY, self::RECEIVABLE_DIRECTORY] as $directory) {
            if (str_starts_with($path, '/upload/' . $directory . '/')) {
                return true;
            }
        }

        return preg_match(
            '#^/data/imgs/\d{8}/(?:payment|receipt)_[a-f0-9]{24}\.(?:jpg|jpeg|png|gif|webp)$#',
            $path
        ) === 1;
    }
}

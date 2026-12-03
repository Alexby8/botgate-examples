<?php
declare(strict_types=1);

use Google\Cloud\Vision\V1\{AnnotateImageRequest, BatchAnnotateImagesRequest, Feature, Image};
use Google\Cloud\Vision\V1\Client\ImageAnnotatorClient;
use Google\Cloud\Vision\V1\Feature\Type;

function receiptText(string $bytes): string
{
    $item = (new AnnotateImageRequest())
        ->setImage((new Image())->setContent($bytes))
        ->setFeatures([(new Feature())->setType(Type::DOCUMENT_TEXT_DETECTION)]);
    $request = (new BatchAnnotateImagesRequest())->setRequests([$item]);
    $vision = new ImageAnnotatorClient();
    try {
        $items = $vision->batchAnnotateImages($request)->getResponses();
        if (count($items) !== 1) {
            throw new RuntimeException('Vision не вернул результат для снимка');
        }
        $error = $items[0]->getError();
        if ($error !== null && $error->getCode() !== 0) {
            throw new RuntimeException('Vision вернул ошибку ' . $error->getCode());
        }
        return $items[0]->getFullTextAnnotation()?->getText() ?? '';
    } finally {
        $vision->close();
    }
}

<?php declare(strict_types = 1);

namespace Contributte\ImageStorage\Macros;

use Contributte\ImageStorage\Image;
use Latte;
use Latte\Compiler;
use Latte\MacroNode;
use Latte\PhpWriter;

class Macros extends Latte\Macros\MacroSet
{

	public static function install(Compiler $compiler): Macros
	{
		$set = new static($compiler);

		$set->addMacro('img', [$set, 'tagImg'], null, [$set, 'attrImg']);
		$set->addMacro('imgAbs', [$set, 'tagImgAbs'], null, [$set, 'attrImgAbs']);

		$set->addMacro('imgLink', [$set, 'linkImg']);
		$set->addMacro('imgLinkAbs', [$set, 'linkImgAbs']);

		return $set;
	}


	public function tagImg(MacroNode $node, PhpWriter $writer): string
	{
		return $writer->write('$_imgArgs = %node.array; echo \\Contributte\\ImageStorage\\Macros\\Macros::renderImg($imageStorage->forWeb($_imgArgs), $basePath, $_imgArgs);');
	}


	public function tagImgAbs(MacroNode $node, PhpWriter $writer): string
	{
		return $writer->write('$_imgArgs = %node.array; echo \\Contributte\\ImageStorage\\Macros\\Macros::renderImg($imageStorage->fromIdentifier($_imgArgs), $baseUrl, $_imgArgs);');
	}


	public function attrImg(MacroNode $node, PhpWriter $writer): string
	{
		return $writer->write('$_img = $imageStorage->forWeb(%node.array); echo \' src="\' . $basePath . "/" . $_img->createLink() . \'"\'');
	}


	public function attrImgAbs(MacroNode $node, PhpWriter $writer): string
	{
		return $writer->write('$_img = $imageStorage->fromIdentifier(%node.array); echo \' src="\' . $baseUrl . "/" . $_img->createLink() . \'"\'');
	}


	public function linkImg(MacroNode $node, PhpWriter $writer): string
	{
		return $writer->write('$_img = $imageStorage->forWeb(%node.array); echo $basePath . "/" . $_img->createLink()');
	}


	public function linkImgAbs(MacroNode $node, PhpWriter $writer): string
	{
		return $writer->write('$_img = $imageStorage->fromIdentifier(%node.array); echo $baseUrl . "/" . $_img->createLink()');
	}


	/**
	 * Arguments after the quality: class, alt, itemprop, loading. The alt is always there, an empty one marks a decoration.
	 *
	 * @param mixed[] $args
	 */
	public static function renderImg(Image $image, string $base, array $args): string
	{
		$attributes = ['src' => $base . '/' . $image->createLink(), 'alt' => (string) ($args[5] ?? '')];

		foreach ([4 => 'class', 6 => 'itemprop', 7 => 'loading'] as $index => $name) {
			if (isset($args[$index]) && $args[$index] !== '') {
				$attributes[$name] = (string) $args[$index];
			}
		}

		$html = '';
		foreach ($attributes as $name => $value) {
			$html .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}

		return '<img' . $html . '>';
	}

}

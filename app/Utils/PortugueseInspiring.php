<?php

namespace App\Utils;

use Illuminate\Support\Collection;
use Illuminate\Support\Stringable;

/**
 * Provérbios portugueses, no lugar das citações em inglês do Laravel (Inspiring).
 * Cada entrada tem a forma "texto - autor" e é partida no hífen: o texto não pode ter hífenes
 * (por isso "molha se" e não "molha-se").
 */
class PortugueseInspiring
{
    public static function quote(): string
    {
        return static::formatForConsole(static::quotes()->random());
    }

    public static function quotes(): Collection
    {
        return new Collection([
            'A ambição cerra o coração. - Provérbio português',
            'A cavalo dado não se olha o dente. - Provérbio português',
            'A galinha do vizinho é sempre melhor que a minha. - Provérbio português',
            'A ignorância é a mãe de todas as doenças. - Provérbio português',
            'A laranja de manhã é ouro, à tarde é prata e à noite mata. - Provérbio português',
            'A necessidade aguça o engenho. - Provérbio português',
            'A noite é boa conselheira. - Provérbio português',
            'A ocasião faz o ladrão. - Provérbio português',
            'A palavra é de prata e o silêncio é de ouro. - Provérbio português',
            'Água mole em pedra dura, tanto bate até que fura. - Provérbio português',
            'Amigos, amigos, negócios à parte. - Provérbio português',
            'Cada macaco no seu galho. - Provérbio português',
            'Cão que ladra não morde. - Provérbio português',
            'Grão a grão, enche a galinha o papo. - Provérbio português',
            'Devagar se vai ao longe. - Provérbio português',
            'Em terra de cegos, quem tem um olho é rei. - Provérbio português',
            'Filho de peixe sabe nadar. - Provérbio português',
            'Mais vale um pássaro na mão do que dois a voar. - Provérbio português',
            'Mais vale tarde do que nunca. - Provérbio português',
            'Nem tudo o que reluz é ouro. - Provérbio português',
            'O seguro morreu de velho. - Provérbio português',
            'Para bom entendedor, meia palavra basta. - Provérbio português',
            'Quem cala consente. - Provérbio português',
            'Quem espera, sempre alcança. - Provérbio português',
            'Quem não arrisca, não petisca. - Provérbio português',
            'Quem semeia ventos colhe tempestades. - Provérbio português',
            'Quem tem boca vai a Roma. - Provérbio português',
            'Santos da casa não fazem milagres. - Provérbio português',
            'Quem tudo quer, tudo perde. - Provérbio português',
            'Quando um burro fala, o outro baixa a orelha. - Provérbio português',
            'Quem corre por gosto não cansa. - Provérbio português',
            'À noite todos os gatos são pardos. - Provérbio português',
            'Abrir a boca é pagar promessa. - Provérbio português',
            'Água parada não move moinho. - Provérbio português',
            'Antes só que mal acompanhado. - Provérbio português',
            'Com vinagre não se apanham moscas. - Provérbio português',
            'Deitar cedo e cedo erguer dá saúde e faz crescer. - Provérbio português',
            'Depois da tempestade vem a bonança. - Provérbio português',
            'Deus escreve direito por linhas tortas. - Provérbio português',
            'Em casa de ferreiro, espeto de pau. - Provérbio português',
            'Enquanto há vida, há esperança. - Provérbio português',
            'Gato escaldado, de água fria tem medo. - Provérbio português',
            'Há males que vêm por bem. - Provérbio português',
            'Homem prevenido vale por dois. - Provérbio português',
            'Mais depressa se apanha um mentiroso que um coxo. - Provérbio português',
            'Muito riso, pouco siso. - Provérbio português',
            'Não deixes para amanhã o que podes fazer hoje. - Provérbio português',
            'O apressado come cru. - Provérbio português',
            'O barato sai caro. - Provérbio português',
            'O que arde cura. - Provérbio português',
            'O prometido é devido. - Provérbio português',
            'Onde há fumo, há fogo. - Provérbio português',
            'Pior cego é o que não quer ver. - Provérbio português',
            'Quem anda à chuva, molha se. - Provérbio português',
            'Quem casa quer casa. - Provérbio português',
            'Quem conta um conto, acrescenta um ponto. - Provérbio português',
            'Quem espera desespera. - Provérbio português',
            'Quem não chora, não mama. - Provérbio português',
            'Quem muito fala, pouco acerta. - Provérbio português',
            'Quem tem telhados de vidro não deve atirar pedras. - Provérbio português',
            'Roupa suja lava se em casa. - Provérbio português',
            'Uma mão lava a outra e as duas lavam a cara. - Provérbio português',
            'Vão se os anéis, ficam os dedos. - Provérbio português',
        ]);
    }

    protected static function formatForConsole(string $quote): string
    {
        [$text, $author] = (new Stringable($quote))->explode('-');

        return sprintf(
            "\n  <options=bold>“ %s ”</>\n  <fg=gray>— %s</>\n",
            trim($text),
            trim($author)
        );
    }
}

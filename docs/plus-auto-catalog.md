# Nomenclatorul Plus-Auto pentru autoturisme

Verificare din 2 decembrie 2026. Am comparat toate paginile de mărci, modele, categorii și parametri auto din API cu catalogul iaAuto din Laragon. [Documentația Plus-Auto](https://api.plus-auto.ro/docs/)

| Rezultat | Număr |
|---|---:|
| Mărci Plus-Auto | 190 |
| Mărci cu asociere în iaAuto | 111 |
| Coduri de model Plus-Auto | 2.716 |
| Coduri cu asociere în iaAuto | 2.196 |
| Coduri fără echivalent confirmat, cu marca disponibilă | 310 |
| Coduri care depind de mărci fără echivalent confirmat | 210 |

Importul caută o asociere unică după nume sau cod. [Dicționarul Plus-Auto](../resources/feeds/plus-auto-catalog.php) conține și echivalențele confirmate pe marcă, inclusiv variantele din aceeași familie când iaAuto grupează modelele. Valoarea explicită `andere` se poate asocia cu opțiunea locală «Alt model» a mărcii.

Tabelul măsoară asocierile din catalog și dicționar, înainte de încadrarea generică. Pentru o marcă identificată și un model necunoscut, importul refolosește opțiunea generică existentă sub acea marcă. Anunțurile cu mărci fără corespondent sau fără model recunoscut și fără opțiune generică sunt omise. În Admin → Import anunțuri → Istoric mapări Plus-Auto sunt afișate codurile și un anunț exemplu pentru fiecare caz confirmat la probă, import sau sincronizare. Dacă modelul primește ulterior o asociere, următoarea sincronizare îl aplică pe anunț și marchează intrarea ca rezolvată.

Codul Toyota `aygo` are eticheta Plus-Auto «Aygo (X)». Catalogul iaAuto are atât Aygo, cât și Aygo X. Asocierea actuală găsește Aygo după cod. Pentru o intrare Aygo X cu același cod este necesară confirmarea variantei.

## Caroserie, combustibil și cutie

| Câmp | Echivalențe disponibile | Valori fără echivalent confirmat |
|---|---|---|
| Caroserie | `limousine` → Sedan, `estatecar` → Break, `smallcar` → Hatchback, `offroad` → SUV | `cabrio`, `van`, `othercar`, `sportscar` |
| Combustibil | `petrol` → Benzină, `diesel` → Motorină, `lpg` → GPL, `electricity` → Electric, `hybrid` și `hybrid_diesel` → Hibrid | `cng`, `hydrogenium`, `ethanol`, `other` |
| Cutie | `manual_gear` → Manuală, `automatic_gear` → Automată | `semiautomatic_gear` |

Câmpurile opționale fără echivalent apar ca avertismente. `sportscar` grupează în Plus-Auto «Sport / Coupé» și poate include modele hatchback, cum este MINI Cooper SE din feedul verificat. Nomenclatorul API pentru autoturisme verificat nu a expus o listă de valori pentru tracțiune.

## Mărci fără echivalent confirmat

Cele 79 de intrări includ și valoarea generică «Altele».

| Cod Plus-Auto | Marcă | Coduri de model |
|---|---|---|
| `ac` | AC | `andere` |
| `alpina` | ALPINA | `b10`, `b12`, `b3`, `b4`, `b5`, `b6`, `b7`, `b8`, `d_10`, `d3`, `d3_s`, `d4`, `d4_s`, `d5`, `roadster_s`, `xb7`, `xd3`, `xd4`, `andere` |
| `alvis` | Alvis | `andere` |
| `ariel` | Ariel | `atom`, `andere` |
| `artega` | Artega | `gt`, `andere` |
| `asia_motors` | Asia Motors | `rocsta`, `andere` |
| `austin_healey` | Austin Healey | `andere` |
| `auto_union` | Auto Union | `andere` |
| `autobianchi` | Autobianchi | `andere` |
| `barkas` | Barkas | `b1000`, `andere` |
| `baw` | BAW | `212`, `andere` |
| `benda` | Benda | — |
| `bizzarrini` | Bizzarrini | `andere` |
| `boldmen` | Boldmen | `cr4`, `andere` |
| `borgward` | Borgward | `andere` |
| `bovensiepen` | Bovensiepen | `andere` |
| `brilliance` | Brilliance | `bc3`, `bs2`, `bs4`, `bs6`, `andere` |
| `casalini` | Casalini | `andere` |
| `caterham` | Caterham | `andere` |
| `changan` | Changan | `deepal_s05`, `deepal_s07`, `andere` |
| `cobra` | Cobra | `andere` |
| `corvette` | Corvette | `c1`, `c2`, `c3`, `c4`, `c5`, `c6`, `c7`, `c8`, `z06`, `zr_1`, `andere` |
| `dallara` | Dallara | `stradale`, `andere` |
| `datsun` | Datsun | `240z`, `andere` |
| `delahaye` | Delahaye | `andere` |
| `delorean` | DeLorean | `dmc-12`, `andere` |
| `detomaso` | DeTomaso | `guarà`, `pantera`, `andere` |
| `dfm` | DFM | `forthing_3`, `forthing_4`, `forthing_5`, `forthing_7`, `forthing_9`, `andere` |
| `dongfeng` | Dongfeng | `box`, `huge`, `andere` |
| `donkervoort` | Donkervoort | `d8`, `f22`, `p24`, `s7`, `s8`, `andere` |
| `e.go` | e.GO | `e.wave_x`, `life`, `andere` |
| `estrima` | Estrima | `andere` |
| `facel_vega` | Facel Vega | `andere` |
| `fisker` | Fisker | `karma`, `ocean`, `andere` |
| `foton` | Foton | `3`, `4`, `andere` |
| `gemballa` | Gemballa | `andere` |
| `gwm` | GWM | `haval_h6`, `haval_h7`, `haval_jolion_max`, `haval_jolion_pro`, `ora_03`, `ora_07`, `ora_5`, `wey_03`, `wey_05`, `andere` |
| `hamann` | Hamann | `andere` |
| `heinkel` | Heinkel | `andere` |
| `hongqi` | Hongqi | `e-hs9`, `h9`, `hs5`, `andere` |
| `horch` | Horch | `andere` |
| `invicta` | Invicta | `andere` |
| `jaecoo` | JAECOO | `5`, `7`, `andere` |
| `jiayuan` | Jiayuan | `city_spirit`, `andere` |
| `ktm` | KTM | `x-bow`, `andere` |
| `landwind` | Landwind | `cv-9`, `s`, `sc2`, `sc4`, `andere` |
| `levc` | LEVC | `andere` |
| `linktour` | Linktour | `alumi`, `andere` |
| `mhero` | M-HERO | `ii_817`, `andere` |
| `man` | MAN | `tge`, `andere` |
| `messerschmitt` | Messerschmitt | `andere` |
| `oldsmobile` | Oldsmobile | `bravada`, `custom_cruiser`, `cutlass`, `delta_88`, `silhouette`, `supreme`, `toronado`, `andere` |
| `omoda` | OMODA | `5`, `5_ev`, `7`, `9`, `andere` |
| `ora` | ORA | `funky_cat`, `andere` |
| `packard` | Packard | `andere` |
| `pagani` | Pagani | `huayra`, `zonda`, `andere` |
| `piaggio` | Piaggio | `ape`, `ape_tm`, `porter`, `andere` |
| `riley` | Riley | `andere` |
| `rimac` | Rimac | `nevera`, `andere` |
| `ruf` | Ruf | `andere` |
| `santana` | Santana | `andere` |
| `silence` | Silence | `s04`, `andere` |
| `simca` | Simca | `andere` |
| `speedart` | speedART | `andere` |
| `spyker` | Spyker | `c8`, `c8_aileron`, `c8_double_12_s`, `c8_laviolette_swb`, `c8_spyder_swb`, `andere` |
| `talbot` | Talbot | `horizon`, `samba`, `andere` |
| `techart` | TECHART | `andere` |
| `togg` | Togg | `t10f`, `t10x`, `andere` |
| `tyn-e` | TYN-e | `andere` |
| `venucia` | Venucia | `v-online`, `andere` |
| `vincent` | Vincent | `andere` |
| `vinfast` | VinFast | `vf6`, `vf7`, `v8`, `v9`, `andere` |
| `voyah` | Voyah | `dream`, `free`, `andere` |
| `wartburg` | Wartburg | `311`, `353`, `andere` |
| `westfield` | Westfield | `andere` |
| `wey` | WEY | `coffee_01`, `coffee_02`, `andere` |
| `wiesmann` | Wiesmann | `mf_25`, `mf_28`, `mf_3`, `mf_30`, `mf_35`, `mf_4`, `mf_5`, `andere` |
| `zhidou` | Zhidou | `andere` |
| `andere` | Altele | `andere` |

## Modele fără echivalent confirmat, cu marcă disponibilă

| Marcă | Coduri Plus-Auto |
|---|---|
| Abarth | `500e` 500e, `600e` 600e, `punto_evo` Punto Evo |
| Aiways | `andere` Altele |
| Aixam | `ambition` Ambition, `minauto` MinAuto |
| Alfa Romeo | `8c` 8C |
| Alpine | `a390` A390, `andere` Altele |
| Aston Martin | `ar1` AR1, `db` DB, `db12` DB12, `v12_speedster` V12 Speedster, `valhalla` Valhalla |
| Audi | `a2_e-tron` A2 e-tron, `a6_e-tron` A6 e-tron, `q1` Q1, `q9` Q9, `s6_e-tron` S6 e-tron, `sq6_e-tron` SQ6 e-tron |
| BAIC | `bj20` BJ20, `bj40` BJ40, `senova_d20` Senova D20, `senova_x25` Senova X25, `senova_x35` Senova X35, `senova_x55` Senova X55, `senova_x65` Senova X65, `andere` Altele |
| Bentley | `s2` S2 |
| BMW | `2002` 2002, `x7_m` X7 M50 |
| BYD | `dolphin_surf` DOLPHIN SURF, `etp_3` ETP 3, `seal_05` SEAL 5, `seal_06` SEAL 6, `andere` Altele |
| Cadillac | `lyriq` LYRIQ, `optiq` OPTIQ, `vistiq` VISTIQ |
| Cenntro | `andere` Altele |
| Chevrolet | `c1500` C1500, `citation` Citation, `k1500` K1500, `k30` K30, `niva` Niva |
| Chrysler | `200` 200, `imperial` Imperial |
| Citroën | `ami` AMI, `e-mehari` E-MEHARI |
| Cupra | `arona` Arona, `ibiza` Ibiza, `raval` Raval, `andere` Altele |
| Dacia | `striker` Striker |
| Daihatsu | `feroza_sportrak` Feroza/Sportrak, `rocky_fourtrak` Rocky/Fourtrak |
| DFSK | `fengo` Fengon, `fengon_7` Fengon 7, `forthing_4` Forthing 4, `forthing_5` Forthing 5, `forthing_9` Forthing 9, `glory` Glory, `k01` K01, `rich_6` Rich 6, `seres_5` Seres 5, `andere` Altele |
| Dodge | `coronet` Coronet, `demon` Demon |
| DS Automobiles | `no8` Nº8, `andere` Altele |
| Elaris | `andere` Altele |
| Ferrari | `12cilindri` 12Cilindri, `246` 246, `250` 250, `275` 275, `288` 288, `296_speciale` 296 Speciale, `330` 330, `365` 365, `750` 750, `849_testarossa` 849 Testarossa, `amalfi` Amalfi, `daytona` Daytona, `dino_gt4` Dino GT4, `monza` Monza |
| Fiat | `124_spider` 124 Spider, `marengo` Marengo, `new_panda` New Panda, `topolino` Topolino |
| Ford | `express` Express, `f_100` F 100, `flex` Flex, `grand_tourneo` Grand Tourneo, `transit_courier` Transit Courier |
| Geely | `e2` E2, `e5` E5, `monjaro_em-i` Monjaro EM-i, `starray_em-i` Starray EM-i, `andere` Altele |
| Genesis | `g90` G90, `andere` Altele |
| Grecav | `andere` Altele |
| Haval | `h7` H7, `jolionmax` Jolion Max, `jolionpro` Jolion Pro, `andere` Altele |
| Holden | `andere` Altele |
| Honda | `clarity` Clarity, `e` e |
| Hyundai | `h_100` H 100, `ioniq_3` IONIQ 3, `ioniq_6` IONIQ 6, `ioniq_9` IONIQ 9, `nexo` NEXO |
| INEOS | `andere` Altele |
| Infiniti | `fx` FX, `qx60` QX60 |
| Iveco | `andere` Altele |
| JAC | `andere` Altele |
| Jetour | `andere` Altele |
| KGM | `andere` Altele |
| Kia | `borrego` Borrego, `ev2` EV2, `ev5` EV5, `k2500` K2500, `k2700` K2700, `k4` K4, `mini` Mini, `pv5` PV5, `seltos` Seltos |
| Koenigsegg | `ccr` CCR, `ccxr` CCXR, `andere` Altele |
| Lada | `1200` 1200, `2107` 2107, `taiga` Taiga, `urban` Urban |
| Lamborghini | `temerario` Temerario |
| Lancia | `flaminia` Flaminia |
| Land Rover | `serie_i` Serie I, `serie_ii` Serie II, `serie_iii` Serie III |
| Leapmotor | `b03x` B03X, `b05` B05, `b10` B10, `andere` Altele |
| Ligier | `js_60` JS 60, `myli` Myli |
| Lotus | `emeya` Emeya, `super_seven` Super Seven |
| Lucid | `andere` Altele |
| Lynk&Co | `andere` Altele |
| Mahindra | `andere` Altele |
| Maxus | `deliver_7` Deliver 7, `edeliver_9` eDeliver 9, `eterron_9` eTerron 9, `euniq_5` Euniq 5, `t60_max` T60 MAX, `t90` T90, `andere` Altele |
| Maybach | `pullman` Pullman, `s650` S650 |
| Mazda | `cx‑6e` CX-6e, `cx6e` CX-6e |
| McLaren | `650s` 650S, `650s_coupe` 650S Coupé, `650s_spider` 650S Spider, `675lt_spider` 675LT Spider, `750s` 750S, `765` 765, `artura` Artura, `gts` GTS, `senna_gtr` Senna GTR, `speedtail` Speedtail |
| Mercedes-Benz | `200` 200, `220` 220, `230` 230, `240` 240, `250` 250, `260` 260, `270` 270, `280` 280, `290` 290, `300` 300, `320` 320, `350` 350, `380` 380, `400` 400, `416` 416, `420` 420, `450` 450, `500` 500, `560` 560, `600` 600, `vle` VLE |
| MG | `im5` IM5, `im6` IM6, `mg4_ev_urban` MG4 EV Urban, `mga` MGA, `mgf` MGF, `midget` Midget, `montego` Montego, `s6_ev` S6 EV, `s9` S9, `td` TD, `tf` TF, `zr` ZR, `zt` ZT, `andere` Altele |
| Microcar | `mc1` MC1, `mc2` MC2 |
| Microlino | `pioneer` Pioneer, `andere` Altele |
| MINI | `1000` 1000, `1300` 1300, `aceman` Aceman, `aceman_e` Aceman E, `aceman_se` Aceman SE, `cooper_coupe` Cooper Coupé, `cooper_s_coupe` Cooper S Coupé, `cooper_sd_coupe` Cooper SD Coupé, `john_cooper_works_aceman` John Cooper Works Aceman, `john_cooper_works_coupe` John Cooper Works Coupé |
| Mitsubishi | `pick-up` Pick-up |
| Morgan | `plus_6` Plus 6, `supersport` Supersport |
| NIO | `el6` EL6, `el7` EL7, `el8` EL8, `et5` ET5, `andere` Altele |
| Nissan | `cabstar` Cabstar, `cargo` Cargo, `nv250` NV250, `townstar` Townstar |
| Opel | `cavalier` Cavalier, `rocks-e` Rocks-e |
| Peugeot | `j5` J5, `tepee` TePee |
| Plymouth | `andere` Altele |
| Polestar | `4` 4, `5` 5, `andere` Altele |
| Porsche | `918` 918 |
| Renault | `alpine_a110` Alpine A110, `alpine_a310` Alpine A310, `alpine_v6` Alpine V6, `coupe` Coupe, `mascott` Mascott, `p_1400` P 1400, `r_6` R 6, `rapid` Rapid, `spider` Spider |
| Seres | `andere` Altele |
| Skoda | `epiq` Epiq, `peaq` Peaq, `pick-up` Pick-up |
| Smart | `five` #5 |
| Studebaker | `andere` Altele |
| Subaru | `eoutback` E-Outback, `uncharted` UNCHARTED |
| Suzuki | `e_vitara` e Vitara, `ik-2` iK-2 |
| SWM | `g03` G03, `g05` G05, `andere` Altele |
| Tata | `telcosport` Telcosport |
| Tesla | `andere` Altele |
| Toyota | `avensis_verso` Avensis Verso, `dyna` Dyna, `fcv` FCV, `gr86` GR86, `mirai` Mirai, `proace_city` Proace City (Verso), `proace_max` Proace Max, `verso-s` Verso-S |
| Triumph | `moss` Moss |
| Volkswagen | `id._cross` ID. Cross, `id._polo` ID. Polo, `id._tiguan` ID. Tiguan, `lt` LT, `routan` Routan, `t1__model_all` T1, `t2__model_all` T2, `t3__model_other` T3 altele, `t3_kombi` T3 Kombi, `t4__model_other` T4 altele, `t4_kombi` T4 Kombi, `t5__model_other` T5 altele, `t5_kombi` T5 Kombi, `t5_shuttle` T5 Shuttle, `t6__model_other` T6 altele, `t6_kombi` T6 Kombi, `t7_kombi` T7 Kombi, `t7__model_other` T7 other, `taro` Taro, `xl1` XL1 |
| Volvo | `262` 262, `264` 264, `780` 780, `es90` ES90, `ex60` EX60 |
| XEV | `andere` Altele |
| XPENG | `g6` G6, `l03` L03, `x9` X9, `andere` Altele |
| Zeekr | `7gt` 7GT, `7x` 7X, `andere` Altele |

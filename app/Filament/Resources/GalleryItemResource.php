<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\GalleryItemResource\Pages;
use App\Models\GalleryItem;
use App\Support\ClinicRule;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class GalleryItemResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = GalleryItem::class;

    protected static ?string $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationGroup = 'Contenido del Sitio';

    protected static ?string $navigationLabel = 'Galería';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('service_id')
                    ->rule(fn () => ClinicRule::exists('services'))
                    ->relationship('service', 'name')
                    ->searchable()
                    ->preload(),
                Forms\Components\TextInput::make('title'),
                Forms\Components\Textarea::make('description')
                    ->columnSpanFull(),
                Forms\Components\FileUpload::make('before_image_path')
                    ->image()
                    ->disk('public')
                    ->visibility('public')
                    ->directory('gallery/before')
                    ->imageEditor(),
                Forms\Components\FileUpload::make('after_image_path')
                    ->image()
                    ->disk('public')
                    ->visibility('public')
                    ->directory('gallery/after')
                    ->imageEditor(),
                Forms\Components\FileUpload::make('image_path')
                    ->image()
                    ->disk('public')
                    ->visibility('public')
                    ->directory('gallery/single')
                    ->imageEditor(),
                Forms\Components\Select::make('type')
                    ->label('Formato')
                    ->required()
                    ->default('single')
                    ->live()
                    ->options([
                        'before_after' => 'Antes / Después',
                        'single' => 'Imagen única',
                        'video' => 'Video',
                    ]),
                Forms\Components\FileUpload::make('video_url')
                    ->label('Video para resultados')
                    ->disk('public')
                    ->visibility('public')
                    ->directory('gallery/videos')
                    ->acceptedFileTypes([
                        'video/mp4',
                        'video/webm',
                        'video/quicktime',
                    ])
                    ->maxSize(102400)
                    ->openable()
                    ->downloadable()
                    ->helperText('Sube videos MP4/WEBM/MOV (máx. 100 MB). Estos videos se muestran en la sección Resultados del Home.')
                    ->visible(fn (Forms\Get $get): bool => $get('type') === 'video')
                    ->required(fn (Forms\Get $get): bool => $get('type') === 'video'),
                Forms\Components\Toggle::make('is_featured')
                    ->label('Destacado (también aparece en el hero de la portada)')
                    ->helperText('Además de destacarla en Resultados, la imagen aparece en el mosaico del hero de la portada (máx. 4, por orden; se necesitan al menos 2). Marca solo fotos con consentimiento del paciente. Los videos no se muestran en el hero.')
                    ->required(),
                Forms\Components\Toggle::make('is_active')
                    ->required(),
                Forms\Components\TextInput::make('sort_order')
                    ->required()
                    ->numeric()
                    ->default(0),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('service.name')
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->searchable(),
                Tables\Columns\ImageColumn::make('before_image_path')->label('Antes')->disk('public'),
                Tables\Columns\ImageColumn::make('after_image_path')->label('Después')->disk('public'),
                Tables\Columns\ImageColumn::make('image_path')->label('Imagen')->disk('public'),
                Tables\Columns\TextColumn::make('type')
                    ->badge(),
                Tables\Columns\IconColumn::make('is_featured')
                    ->boolean(),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
                Tables\Columns\TextColumn::make('sort_order')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGalleryItems::route('/'),
            'create' => Pages\CreateGalleryItem::route('/create'),
            'edit' => Pages\EditGalleryItem::route('/{record}/edit'),
        ];
    }
}
